'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const pageSource = fs.readFileSync(
    require('node:path').join(__dirname, '..', 'pages', 'verify-otp.php'),
    'utf8'
);
const inlineScripts = [...pageSource.matchAll(/<script>([\s\S]*?)<\/script>/g)];
assert.ok(inlineScripts.length > 0, 'OTP page should contain its form behavior script.');

const form = {
    dataset: {},
    listeners: {},
    addEventListener(type, listener) {
        this.listeners[type] = listener;
    }
};
const button = {
    disabled: false,
    attributes: {},
    textContent: 'Verify and Continue',
    setAttribute(name, value) {
        this.attributes[name] = value;
    }
};
const resendButton = {
    disabled: false,
    addEventListener() {}
};
const document = {
    getElementById(id) {
        return {
            'verify-otp-form': form,
            'verify-otp-btn': button,
            'resend-otp-btn': resendButton
        }[id] || null;
    }
};

vm.runInNewContext(inlineScripts[inlineScripts.length - 1][1], {
    document,
    window: {
        setInterval() {
            return 1;
        },
        clearInterval() {}
    }
});

assert.match(pageSource, /<input type="hidden" name="verify_otp" value="1">/);
assert.equal(typeof form.listeners.submit, 'function');

let preventedSubmissions = 0;
form.listeners.submit({
    preventDefault() {
        preventedSubmissions += 1;
    }
});
form.listeners.submit({
    preventDefault() {
        preventedSubmissions += 1;
    }
});

assert.equal(preventedSubmissions, 1, 'Only a repeated submit should be prevented.');
assert.equal(form.dataset.verifying, 'true');
assert.equal(button.disabled, true);
assert.equal(button.attributes['aria-busy'], 'true');
assert.equal(button.textContent, 'Verifying code...');

console.log('OTP submission guard checks passed.');
