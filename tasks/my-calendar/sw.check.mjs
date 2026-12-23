// Service worker: a meeting reminder gets Open/Dismiss, the agenda does not, Dismiss opens nothing. Run: node tasks/my-calendar/sw.check.mjs
import fs from 'fs';
import vm from 'vm';
import assert from 'assert';
const handlers = {}, shown = [], opened = [];
const items = [
  { event_key: 'a', title: 'Sync · in 10 minutes', body: 'x', url: 'my_calendar.php?d=2027-03-02&event=1' },
  { event_key: 'b', title: "Today's agenda", body: 'y', url: 'my_calendar.php?d=2027-03-02&go=1' },
];
const self = {
  addEventListener: (n, f) => { handlers[n] = f; },
  location: { origin: 'https://x.test' },
  clients: { claim() {}, matchAll: async () => [], openWindow: async (u) => { opened.push(u); } },
  registration: { scope: 'https://x.test/', pushManager: { getSubscription: async () => ({ endpoint: 'e', toJSON: () => ({ keys: {} }) }) }, showNotification: async (t, o) => { shown.push(o); } },
};
const res = { ok: true, json: async () => ({ items }) };
const ctx = vm.createContext({ self, URL, fetch: async () => res, JSON, Promise });
vm.runInContext(fs.readFileSync(new URL('../../pmmd-live-sw.js', import.meta.url), 'utf8'), ctx);
const fire = async (name, extra) => { let p; handlers[name]({ ...extra, waitUntil: (x) => { p = x; } }); await p; };
await fire('push', {});
assert.deepStrictEqual(shown[0].actions.map((a) => a.action).join(), 'open,dismiss');
assert.ok(shown[0].requireInteraction && shown[0].icon);
assert.ok(!shown[1].actions && !shown[1].requireInteraction && shown[1].icon);
const note = { close() {}, data: { url: items[0].url } };
await fire('notificationclick', { action: 'dismiss', notification: note });
assert.strictEqual(opened.length, 0);
await fire('notificationclick', { action: 'open', notification: note });
assert.strictEqual(opened[0], 'https://x.test/' + items[0].url);
res.ok = false; shown.length = 0;
await fire('push', {});
assert.ok(shown[0].icon, 'fallback has the icon');
console.log('my-calendar sw check: PASS');
