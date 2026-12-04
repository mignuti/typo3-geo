/**
 * Mignuti GEO – page properties: loads the GEO check of the page (AJAX route with CSRF token) and shows the traffic
 * light with all checks. Status is never shown by colour alone (symbol + text). No inline script/style (CSP).
 */
const ICONS = { good: '✓', ok: '!', bad: '✕', info: 'i' };

function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text !== undefined && text !== null) n.textContent = String(text);
  return n;
}

function light(status) {
  const l = el('span', 'mgeo-light mgeo-light--' + status);
  l.setAttribute('aria-hidden', 'true');
  ['bad', 'ok', 'good'].forEach((s) => l.appendChild(el('span', 'mgeo-lamp mgeo-lamp--' + s)));
  return l;
}

function render(root, data, L) {
  root.replaceChildren();
  root.dataset.status = data.status || 'none';
  if (data.error) {
    root.appendChild(el('p', 'mgeo-error', data.message || L['status.error']));
    return;
  }
  const head = el('div', 'mgeo-head');
  head.appendChild(light(data.skip ? 'none' : data.status));
  const text = el('div', 'mgeo-headtext');
  const status = el('strong', 'mgeo-status', data.statusLabel);
  status.setAttribute('role', 'status');
  text.appendChild(status);
  if (!data.skip) {
    text.appendChild(el('span', 'mgeo-summary', (L['ui.score'] || '%s').replace('%s', data.score) + ' · ' + data.summary + ' · ' + (L['ui.words'] || '%s').replace('%s', data.words)));
  }
  head.appendChild(text);
  const refresh = el('button', 'btn btn-default btn-sm', L['ui.refresh']);
  refresh.type = 'button';
  refresh.addEventListener('click', () => load(root, L, true));
  head.appendChild(refresh);
  root.appendChild(head);

  if (Array.isArray(data.groups)) {
    const results = el('div', 'mgeo-results');
    let goodHidden = 0;
    data.groups.forEach((g) => {
      const box = el('div', 'mgeo-group');
      const id = 'mgeo-g-' + g.id + '-' + root.dataset.uid;
      const h = el('h3', 'mgeo-group-title', g.title);
      h.id = id;
      box.appendChild(h);
      const ul = el('ul', 'mgeo-checks');
      ul.setAttribute('aria-labelledby', id);
      g.checks.forEach((c) => {
        const li = el('li', 'mgeo-check mgeo-check--' + c.status);
        if (c.status === 'good') {
          li.hidden = true;
          goodHidden++;
        }
        const icon = el('span', 'mgeo-icon mgeo-icon--' + c.status, ICONS[c.status] || '');
        icon.setAttribute('aria-hidden', 'true');
        li.appendChild(icon);
        const body = el('span', 'mgeo-check-body');
        const title = el('span', 'mgeo-check-title');
        title.appendChild(el('span', 'visually-hidden', (L['icon.' + c.status] || c.status) + ': '));
        title.appendChild(document.createTextNode(c.title));
        body.appendChild(title);
        body.appendChild(el('span', 'mgeo-check-text', c.text));
        li.appendChild(body);
        ul.appendChild(li);
      });
      box.appendChild(ul);
      results.appendChild(box);
    });
    root.appendChild(results);
    if (goodHidden > 0) {
      const toggle = el('button', 'btn btn-link btn-sm mgeo-toggle', (L['ui.showGood'] || '%s').replace('%s', goodHidden));
      toggle.type = 'button';
      toggle.setAttribute('aria-expanded', 'false');
      toggle.addEventListener('click', () => {
        root.querySelectorAll('.mgeo-check--good').forEach((li) => { li.hidden = false; });
        toggle.setAttribute('aria-expanded', 'true');
        toggle.remove();
      });
      root.appendChild(toggle);
    }
  }
  const notes = el('div', 'mgeo-notes');
  (data.notes || []).forEach((n) => notes.appendChild(el('p', 'mgeo-note', n)));
  (data.links || []).forEach((lnk) => {
    const p = el('p', 'mgeo-note');
    const a = el('a', '', lnk.label);
    a.href = lnk.href;
    a.target = '_blank';
    a.rel = 'noopener';
    p.appendChild(a);
    notes.appendChild(p);
  });
  if (notes.childNodes.length) root.appendChild(notes);
}

async function load(root, L, refresh) {
  const uid = root.dataset.uid || '';
  if (!/^\d+$/.test(uid)) {
    root.replaceChildren(el('p', 'mgeo-note', L['ui.unsaved']));
    return;
  }
  root.setAttribute('aria-busy', 'true');
  const busy = root.querySelector('.mgeo-status');
  if (busy) busy.textContent = L['status.checking'];
  try {
    const res = await fetch(root.dataset.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Mignuti-Geo-Token': root.dataset.token || '' },
      body: JSON.stringify({ uid: Number(uid), refresh: refresh ? 1 : 0 }),
    });
    const data = await res.json();
    render(root, res.ok ? data : { error: data.error || res.status, message: data.message }, L);
  } catch (e) {
    render(root, { error: 'network', message: L['status.error'] }, L);
  } finally {
    root.removeAttribute('aria-busy');
  }
}

function init() {
  document.querySelectorAll('[data-mgeo]:not([data-mgeo-ready])').forEach((root) => {
    root.setAttribute('data-mgeo-ready', '1');
    let L = {};
    try { L = JSON.parse(root.dataset.labels || '{}'); } catch (e) { L = {}; }
    load(root, L, false);
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
// FormEngine may render the tab later (inline / tabs): look again when the tab is shown.
document.addEventListener('shown.bs.tab', init);
