const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'access-limited.js'), 'utf8');

function makeHarness({expiry, storage = new Map(), now = 0} = {}) {
    let currentTime = now;
    let replacedWith = null;
    const listeners = {};
    const countdown = {textContent: ''};
    const countdownBox = {hidden: false};
    const expired = {hidden: true};
    const retryButton = {
        hidden: true,
        disabled: false,
        addEventListener(type, callback) { this[type] = callback; },
    };
    const card = {
        dataset: {countdownExpires: expiry || '', retryUrl: '/login'},
        querySelector(selector) {
            return {
                '[data-countdown]': countdown,
                '.access-limited-countdown': countdownBox,
                '[data-countdown-expired]': expired,
                '[data-retry-button]': retryButton,
            }[selector] || null;
        },
    };
    const documentRef = {
        readyState: 'complete',
        visibilityState: 'visible',
        querySelector() { return card; },
        addEventListener(type, callback) { listeners[type] = callback; },
    };
    const windowRef = {
        document: documentRef,
        location: {
            origin: 'https://example.test', pathname: '/login', search: '', href: 'https://example.test/login',
            replace(url) { replacedWith = url; },
        },
        sessionStorage: {
            getItem(key) { return storage.get(key) || null; },
            setItem(key, value) { storage.set(key, value); },
        },
        setTimeout(callback) { callback(); return 1; },
        setInterval() { return 2; },
        clearInterval() {},
    };
    windowRef.window = windowRef;

    class TestDate extends Date {}
    TestDate.now = () => currentTime;
    vm.runInNewContext(source, {window: windowRef, Date: TestDate, URL});

    return {
        windowRef,
        documentRef,
        countdown,
        countdownBox,
        expired,
        retryButton,
        listeners,
        storage,
        get replacedWith() { return replacedWith; },
        setNow(value) { currentTime = value; },
    };
}

const harness = makeHarness({expiry: new Date(5000).toISOString()});
assert.equal(harness.countdown.textContent, '00:00:05');

harness.documentRef.visibilityState = 'hidden';
harness.listeners.visibilitychange();
harness.setNow(5000);
harness.documentRef.visibilityState = 'visible';
harness.listeners.visibilitychange();
assert.equal(harness.replacedWith, 'https://example.test/login');
assert.equal(harness.expired.hidden, false);
assert.equal(harness.storage.get('ticketingguard:429:auto-retry:https://example.test/login'), '1');

const secondResponse = makeHarness({expiry: new Date(10000).toISOString(), storage: harness.storage});
secondResponse.documentRef.visibilityState = 'hidden';
secondResponse.listeners.visibilitychange();
secondResponse.setNow(10000);
secondResponse.documentRef.visibilityState = 'visible';
secondResponse.listeners.visibilitychange();
assert.equal(secondResponse.replacedWith, null);
assert.equal(secondResponse.retryButton.hidden, false);
assert.equal(secondResponse.countdown.textContent, '00:00:00');

const indefinite = makeHarness({expiry: ''});
assert.equal(indefinite.countdown.textContent, '');
assert.equal(indefinite.retryButton.hidden, true);
assert.equal(harness.windowRef.TicketingGuardAccessLimited.formatRemaining(3661), '01:01:01');

console.log('access-limited countdown tests passed');
