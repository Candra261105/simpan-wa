/**
 * Test Deduplication System
 * 
 * Run: node test-dedup.js
 */

const { isDuplicate } = require('./src/utils/messageDedup');

console.log('╔════════════════════════════════════════╗');
console.log('║   TEST DEDUPLICATION SYSTEM           ║');
console.log('╚════════════════════════════════════════╝');
console.log('');

// Test data
const sessionKey = 'test_session';
const contactNumber = '628123456789';
const messageId = 'msg_12345';
const messageBody = 'Hello, this is a test message';

console.log('Test 1: First message (should NOT be duplicate)');
const result1 = isDuplicate(sessionKey, contactNumber, messageId, messageBody);
console.log(`   Result: ${result1 ? '❌ DUPLICATE' : '✅ NOT DUPLICATE'}`);
console.log('');

console.log('Test 2: Same message again (should BE duplicate)');
const result2 = isDuplicate(sessionKey, contactNumber, messageId, messageBody);
console.log(`   Result: ${result2 ? '✅ DUPLICATE' : '❌ NOT DUPLICATE'}`);
console.log('');

console.log('Test 3: Different message ID (should NOT be duplicate)');
const result3 = isDuplicate(sessionKey, contactNumber, 'msg_67890', messageBody);
console.log(`   Result: ${result3 ? '❌ DUPLICATE' : '✅ NOT DUPLICATE'}`);
console.log('');

console.log('Test 4: Same message ID, different contact (should NOT be duplicate)');
const result4 = isDuplicate(sessionKey, '628987654321', messageId, messageBody);
console.log(`   Result: ${result4 ? '❌ DUPLICATE' : '✅ NOT DUPLICATE'}`);
console.log('');

console.log('╔════════════════════════════════════════╗');
console.log('║   TEST RESULTS                        ║');
console.log('╚════════════════════════════════════════╝');
console.log('');

if (!result1 && result2 && !result3 && !result4) {
    console.log('✅ ALL TESTS PASSED!');
    console.log('   Deduplication system berfungsi dengan benar.');
    process.exit(0);
} else {
    console.log('❌ TESTS FAILED!');
    console.log('   Ada masalah dengan deduplication system.');
    process.exit(1);
}
