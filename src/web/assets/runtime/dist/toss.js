/**
 * Toss front-end runtime.
 *
 * Three jobs, no dependencies, and it must be safe to run twice — the injector appends it once
 * per response, but a site with Turbo or htmx can replace the body without a fresh page load.
 *
 * 1. Promote gated tags once their category is granted. The tags arrive as a JSON island rather
 *    than as `type="text/plain"` scripts, because a vendor snippet containing `</script>` would
 *    terminate a text/plain block early and spray half a tag into the page.
 * 2. Show and record the consent decision.
 * 3. Show and remember dismissible bars.
 */
(function () {
  if (window.__tossRuntime) { return; }
  window.__tossRuntime = true;

  var STORE = 'toss.dismissed';
  var TOKEN_PATH = 'actions/toss/consent/token';

  function dismissed() {
    try { return JSON.parse(localStorage.getItem(STORE) || '[]'); } catch (e) { return []; }
  }

  function dismiss(key) {
    try {
      var all = dismissed();
      if (all.indexOf(key) === -1) { all.push(key); }
      localStorage.setItem(STORE, JSON.stringify(all.slice(-50)));
    } catch (e) { /* private browsing; the bar simply comes back */ }
  }

  /**
   * Inject a tag's markup so that its scripts actually run.
   *
   * `innerHTML` does not execute injected `<script>` elements, so each one is recreated. This is
   * the entire reason the gating works: nothing runs until this function is called for it.
   */
  function inject(html, target) {
    var holder = document.createElement('div');
    holder.innerHTML = html;

    Array.prototype.slice.call(holder.childNodes).forEach(function (node) {
      if (node.tagName === 'SCRIPT') {
        var script = document.createElement('script');
        for (var i = 0; i < node.attributes.length; i++) {
          script.setAttribute(node.attributes[i].name, node.attributes[i].value);
        }
        script.text = node.text;
        target.appendChild(script);
      } else {
        target.appendChild(node);
      }
    });
  }

  function releaseTags(granted) {
    document.querySelectorAll('script.toss-tags').forEach(function (island) {
      var tags;
      try { tags = JSON.parse(island.textContent || '[]'); } catch (e) { return; }

      var target = island.getAttribute('data-placement') === 'head' ? document.head : document.body;
      var remaining = [];

      tags.forEach(function (tag) {
        if (granted.indexOf(tag.category) !== -1) {
          inject(tag.html, target);
        } else {
          remaining.push(tag);
        }
      });

      // Keep the ones still waiting, so a later "accept" in the same page view releases them
      // without a reload.
      island.textContent = JSON.stringify(remaining);
    });
  }

  function bars() {
    var seen = dismissed();

    document.querySelectorAll('[data-toss-notice]').forEach(function (bar) {
      var key = bar.getAttribute('data-toss-notice');
      if (seen.indexOf(key) === -1) { bar.hidden = false; }
    });

    document.addEventListener('click', function (event) {
      var button = event.target.closest('[data-toss-dismiss]');
      if (!button) { return; }
      var bar = button.closest('[data-toss-notice]');
      if (!bar) { return; }
      bar.hidden = true;
      dismiss(bar.getAttribute('data-toss-notice'));
    });
  }

  var csrf = null;

  function send(url, body) {
    var payload = body;

    if (csrf) {
      payload = Object.assign({}, body);
      payload[csrf.name] = csrf.token;
    }

    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });
  }

  /**
   * POST with one retry after refreshing the CSRF token.
   *
   * A page served from a static cache carries a stale token, or none. Without the retry every
   * consent decision made by a cached visitor would be silently dropped — the failure nobody
   * notices until they wonder why the banner never goes away.
   */
  function post(url, body) {
    return send(url, body).then(function (response) {
      if (response.status !== 400 || csrf) { return response; }

      return fetch('/' + TOKEN_PATH, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.json(); }).then(function (token) {
        csrf = token;
        return send(url, body);
      });
    });
  }

  function consent() {
    var root = document.querySelector('[data-toss-consent-root]');
    if (!root) { return; }

    var config;
    try { config = JSON.parse(root.getAttribute('data-toss-config') || '{}'); } catch (e) { return; }

    var endpoint = '/' + config.endpoint;
    var categories = root.querySelector('.toss-consent__categories');

    if (config.needsAsking) { root.hidden = false; }

    function save(granted) {
      root.hidden = true;
      releaseTags(granted);
      releaseEmbeds(granted);
      post(endpoint, { categories: granted }).catch(function () {
        // The cookie is written server-side; if the request failed the banner comes back on the
        // next page, which is the right failure — better asked twice than silently assumed.
      });
    }

    function chosen() {
      var out = ['necessary'];
      root.querySelectorAll('input[name="categories[]"]:checked').forEach(function (input) {
        if (out.indexOf(input.value) === -1) { out.push(input.value); }
      });
      return out;
    }

    function all() {
      var out = [];
      root.querySelectorAll('input[name="categories[]"]').forEach(function (input) {
        out.push(input.value);
      });
      return out.length ? out : ['necessary'];
    }

    document.addEventListener('click', function (event) {
      var button = event.target.closest('[data-toss-consent]');
      if (!button) { return; }

      var action = button.getAttribute('data-toss-consent');

      if (action === 'accept') { save(all()); }
      else if (action === 'decline') { save(['necessary']); }
      else if (action === 'save') { save(chosen()); }
      else if (action === 'manage') {
        root.classList.add('toss-consent--managing');
        if (categories) { categories.hidden = false; }
      } else if (action === 'open') {
        root.hidden = false;
        root.classList.add('toss-consent--managing');
        if (categories) { categories.hidden = false; }
      }
    });

    if (Array.isArray(config.granted)) { releaseTags(config.granted); releaseEmbeds(config.granted); }
  }

  function acceptButtons() {
    document.addEventListener('click', function (event) {
      var button = event.target.closest('[data-toss-accept]');
      if (!button) { return; }

      var bar = button.closest('[data-toss-notice]');

      post('/' + button.getAttribute('data-toss-endpoint'), {
        accept: [button.getAttribute('data-toss-accept')]
      }).then(function () {
        if (bar) { bar.hidden = true; }
      });
    });
  }

  /**
   * Swap a gated embed back for the markup the `|tossGate` filter took away.
   *
   * The original HTML rides along base64-encoded in an attribute, so an embed containing quotes
   * or a closing script tag cannot break the page it is waiting on.
   */
  function releaseEmbeds(granted) {
    document.querySelectorAll('[data-toss-embed]').forEach(function (placeholder) {
      if (granted.indexOf(placeholder.getAttribute('data-toss-embed')) === -1) { return; }

      var encoded = placeholder.getAttribute('data-toss-embed-html');
      if (!encoded) { return; }

      var holder = document.createElement('div');
      try { holder.innerHTML = atob(encoded); } catch (e) { return; }

      placeholder.replaceWith.apply(placeholder, Array.prototype.slice.call(holder.childNodes));
    });
  }

  function start() {
    if (window.Craft && window.Craft.csrfTokenName && window.Craft.csrfTokenValue) {
      csrf = { name: window.Craft.csrfTokenName, token: window.Craft.csrfTokenValue };
    }

    bars();
    consent();
    acceptButtons();

    // Sites with no consent kit still have gated tags if somebody categorised a script — release
    // whatever the server already marked as granted.
    document.querySelectorAll('script.toss-tags').forEach(function (island) {
      var tags;
      try { tags = JSON.parse(island.textContent || '[]'); } catch (e) { return; }
      var granted = tags.filter(function (t) { return t.granted; }).map(function (t) { return t.category; });
      if (granted.length) { releaseTags(granted); releaseEmbeds(granted); }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
