/* ============================================================================
   LIVE CONVERSATION — VSahha's answers appear in the open conversation without a reload.

   Only on a page that shows a conversation ([data-live-thread]: Messages, a claim, a
   pre-authorization). Every 3 seconds, while the tab is visible, the page asks
   /live/messages for a fingerprint of the conversations (read from the portal's own
   database: the CRM's message events arrive by webhook the moment VSahha writes).
   When it changes, the page asks the server for itself again and lays the new
   messages, and the list of conversations, over the old ones. The composer is
   outside those blocks: what is being typed stays as it is.
   ========================================================================== */
(function () {
  "use strict";
  var EVERY = 3000;
  var last = null;
  var busy = false;

  function blocks(root) { return Array.prototype.slice.call(root.querySelectorAll("[data-live-thread], [data-live-threads]")); }
  function keyOf(el) { return el.hasAttribute("data-live-thread") ? '[data-live-thread="' + el.getAttribute("data-live-thread") + '"]' : "[data-live-threads]"; }

  function nearBottom() {
    return window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 160;
  }

  function redraw() {
    return fetch(location.href, { credentials: "same-origin", headers: { "X-Live": "1" } })
      .then(function (r) {
        if (!r.ok || (r.headers.get("content-type") || "").indexOf("text/html") < 0) throw new Error("not a page");
        return r.text();
      })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, "text/html");
        var follow = nearBottom();
        var arrived = [];
        blocks(document).forEach(function (el) {
          var next = doc.querySelector(keyOf(el));
          if (!next || next.innerHTML === el.innerHTML) return;
          var known = {};
          Array.prototype.forEach.call(el.querySelectorAll("[data-msg]"), function (m) { known[m.getAttribute("data-msg")] = 1; });
          el.innerHTML = next.innerHTML;
          Array.prototype.forEach.call(el.querySelectorAll("[data-msg]"), function (m) {
            if (!known[m.getAttribute("data-msg")]) { m.classList.add("is-new"); arrived.push(m); }
          });
        });
        /* the newest message is brought into view when the reader was already at the end */
        if (arrived.length && follow) arrived[arrived.length - 1].scrollIntoView({ block: "nearest" });
      });
  }

  function tick() {
    if (busy || document.hidden || !document.querySelector("[data-live-thread]")) return;
    busy = true;
    fetch("/live/messages", { credentials: "same-origin", headers: { Accept: "application/json" } })
      .then(function (r) { if (!r.ok) throw new Error("live " + r.status); return r.json(); })
      .then(function (j) {
        if (last === null) { last = j.sig; return; }
        if (j.sig === last) return;
        return redraw().then(function () { last = j.sig; });
      })
      .catch(function () { /* offline or signed out: the next tick tries again */ })
      .then(function () { busy = false; });
  }

  if (!document.querySelector("[data-live-thread]")) return;
  setInterval(tick, EVERY);
  document.addEventListener("visibilitychange", function () { if (!document.hidden) tick(); });
  tick();
})();
