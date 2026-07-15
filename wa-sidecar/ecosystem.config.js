module.exports = {
    apps: [{
        name: 'whatsapp-sidecar',
        script: 'server.js',
        instances: 1,
        exec_mode: 'fork',
        autorestart: true,
        watch: false,
        max_memory_restart: '1G',
        
        // Environment
        env: {
            NODE_ENV: 'production',
            PORT: 3001
        },
        
        // Log configuration
        error_file: './logs/pm2-error.log',
        out_file: './logs/pm2-out.log',
        log_date_format: 'YYYY-MM-DD HH:mm:ss',
        merge_logs: true,
        
        // Restart strategy
        min_uptime: '10s',          // Minimum uptime untuk dianggap sukses
        max_restarts: 5,             // Max 5x restart dalam window
        restart_delay: 4000,         // Delay 4 detik antar restart
        
        // Auto-restart setiap hari jam 3 pagi (optional, comment jika tidak perlu)
        // cron_restart: '0 3 * * *',
        
        // Kill timeout
        kill_timeout: 5000,
        
        // Listen timeout
        listen_timeout: 10000,
    }]
};
