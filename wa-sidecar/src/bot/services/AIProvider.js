'use strict';

const axios = require('axios');
const db = require('../../utils/database');
const cryptoUtils = require('../../utils/cryptoUtils');
const logger = require('../../utils/logger');

class AIProvider {
    constructor() {
        this.ollamaUrl = process.env.OLLAMA_URL || 'http://localhost:11434/api/generate';
        this.cache = {
            keys: {},
            lastFetched: 0
        };
        this.CACHE_TTL = 300000; // 5 menit cache untuk keys
    }

    /**
     * Ambil API Key dari Database (terdekripsi)
     */
    async getApiKey(provider) {
        const now = Date.now();
        if (this.cache.keys[provider] && (now - this.cache.lastFetched < this.CACHE_TTL)) {
            return this.cache.keys[provider];
        }

        try {
            const rows = await db.query(
                `SELECT k.encrypted_key, p.slug as provider_slug 
                 FROM provider_api_keys k
                 JOIN ai_providers p ON k.ai_provider_id = p.id
                 WHERE p.slug = ? AND k.is_active = 1
                 LIMIT 1`,
                [provider]
            );

            if (rows.length > 0) {
                const decrypted = cryptoUtils.decrypt(rows[0].encrypted_key);
                this.cache.keys[provider] = decrypted;
                this.cache.lastFetched = now;
                return decrypted;
            }
        } catch (err) {
            logger.error(`AIProvider.getApiKey error: ${err.message}`);
        }

        // Fallback ke .env untuk backward compatibility
        const envKey = process.env[`${provider.toUpperCase()}_API_KEY`];
        return envKey || null;
    }

    async getCompletion(prompt, provider = 'groq') {
        try {
            const providerLower = provider.toLowerCase();
            switch (providerLower) {
                case 'groq':
                    return await this.callGroq(prompt);
                case 'openrouter':
                    return await this.callOpenRouter(prompt);
                case 'gemini':
                case 'google':
                    return await this.callGemini(prompt);
                case 'ollama':
                    return await this.callOllama(prompt);
                default:
                    throw new Error(`Provider ${provider} tidak didukung.`);
            }
        } catch (error) {
            // Mapping Error Quota / Rate Limit ke "Token Habis"
            const errorMsg = error.response?.data?.error?.message || error.message || '';
            const isQuotaError = 
                error.response?.status === 429 || 
                errorMsg.toLowerCase().includes('quota') || 
                errorMsg.toLowerCase().includes('rate limit') ||
                errorMsg.toLowerCase().includes('resource_exhausted');

            if (isQuotaError) {
                logger.warn(`AI Quota Exceeded for ${provider}: ${errorMsg}`);
                return "Token Habis";
            }

            logger.error(`AIProvider Error (${provider}):`, errorMsg);
            return null;
        }
    }

    async callGroq(prompt) {
        const apiKey = await this.getApiKey('groq');
        if (!apiKey) throw new Error("GROQ_API_KEY tidak dikonfigurasi.");

        const response = await axios.post('https://api.groq.com/openai/v1/chat/completions', {
            model: process.env.GROQ_MODEL || 'llama-3.3-70b-versatile',
            messages: [{ role: 'user', content: prompt }],
            temperature: 0.7,
            max_tokens: 1024
        }, {
            headers: {
                'Authorization': `Bearer ${apiKey}`,
                'Content-Type': 'application/json'
            },
            timeout: 15000
        });

        return response.data.choices[0]?.message?.content || null;
    }

    async callOpenRouter(prompt) {
        const apiKey = await this.getApiKey('openrouter');
        if (!apiKey) throw new Error("OPENROUTER_API_KEY tidak dikonfigurasi.");

        const response = await axios.post('https://openrouter.ai/api/v1/chat/completions', {
            model: process.env.OPENROUTER_MODEL || 'google/gemini-pro-1.5',
            messages: [{ role: 'user', content: prompt }]
        }, {
            headers: {
                'Authorization': `Bearer ${apiKey}`,
                'Content-Type': 'application/json',
                'HTTP-Referer': 'https://cortex-pst.test',
                'X-Title': 'Cortex PST'
            },
            timeout: 15000
        });

        return response.data.choices[0]?.message?.content || null;
    }

    async callGemini(prompt) {
        const apiKey = await this.getApiKey('gemini');
        if (!apiKey) throw new Error("GEMINI_API_KEY tidak dikonfigurasi.");

        const model = process.env.GEMINI_MODEL || 'gemini-1.5-flash';
        const url = `https://generativelanguage.googleapis.com/v1beta/models/${model}:generateContent?key=${apiKey}`;

        const response = await axios.post(url, {
            contents: [{ parts: [{ text: prompt }] }]
        }, {
            headers: { 'Content-Type': 'application/json' },
            timeout: 20000
        });

        return response.data.candidates?.[0]?.content?.parts?.[0]?.text || null;
    }

    async callOllama(prompt) {
        const response = await axios.post(this.ollamaUrl, {
            model: process.env.OLLAMA_MODEL || 'llama3',
            prompt: prompt,
            stream: false
        }, {
            timeout: 30000
        });

        return response.data.response || null;
    }
}

module.exports = new AIProvider();
