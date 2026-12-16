const CACHE = "__EMG_HELPER_CACHE__";

self.addEventListener("install", function () {
  self.skipWaiting();
});

self.addEventListener("activate", function (ev) {
  ev.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(
        keys
          .filter(function (k) {
            return k.indexOf("emg-helper-") === 0 && k !== CACHE;
          })
          .map(function (k) {
            return caches.delete(k);
          })
      );
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener("fetch", function (ev) {
  if (ev.request.mode === "navigate") {
    return;
  }
  const url = new URL(ev.request.url);
  if (url.pathname.indexOf("/wp-json/") >= 0) {
    return;
  }
});
