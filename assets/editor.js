/* global ledtranslateEditor */
(() => {
  const messages = window.ledtranslateEditorMessages;
  const config = ledtranslateEditor;
  const get = (id) => document.getElementById('lt-' + id);
  const frame = get('iframe');
  const segment = get('segment');
  const scope = get('scope');
  const text = get('text');
  const language = get('language');
  const search = get('search');
  const save = get('save');
  const viewMode = get('view-mode');
  const returnToPage = get('return-to-page');
  const home = new URL(config.home);
  const encoder = new TextEncoder();
  const excluded = 'script,style,noscript,template,iframe,textarea,code,pre,svg,math,#wpadminbar,[hidden],[data-ledtranslate-switcher]';
  const nodeKeys = new WeakMap();
  const attributeSelector = config.attributes.map((kind) => '[' + kind + ']').join(',');
  const isDefault = () => language.value === 'nl';
  const normalize = (value) => value.replace(/[\s\p{Z}]+/gu, ' ').trim();
  const emptyMaps = () => ({ page: {}, site: {}, legacy: {} });
  let maps = emptyMaps();
  let entries = new Map();
  let selected = '';
  let location;
  let contentReady = false;
  let lookup = 0;
  let revision = 0;
  let marker;
  let pending = false;
  let savedValue = '';
  let selectedLanguage = language.value;
  let activeScope = scope.value;

  const status = (message) => { get('status').textContent = message; };
  const context = () => ({ locale: language.value, page: location.pathname });
  const keyOf = (kind, source) => pageOnlyKinds.has(kind) ? kind : kind + ':' + source;
  const publicUrl = (url, locale) => {
    const translated = new URL(url);
    if (locale !== 'nl') translated.searchParams.set('ledtaal', locale);
    return translated;
  };

  function pageUrl(input) {
    let url;
    try { url = new URL(input, home); } catch { return null; }
    const path = url.pathname.replace(/\/$/, '');
    if (url.origin !== home.origin || url.username || url.password || !url.pathname.startsWith(home.pathname) ||
      /%(?:00|2f|5c)|(?:^|\/)(?:wp-admin|wp-json|wp-login\.php|wp-content|wp-includes|order-pay|order-received)(?:\/|$)/i.test(url.pathname) ||
      /\.(?!html?$)[a-z0-9]{2,6}$/i.test(url.pathname) ||
      (config.accountPath && path === config.accountPath) ||
      config.commercePaths.some((base) => path.startsWith(base + '/'))) {
      return null;
    }
    url.search = '';
    url.hash = '';
    return url;
  }

  async function request(endpoint, values, method = 'GET') {
    const url = new URL(endpoint);
    const params = { method, redirect: 'error', headers: { 'X-WP-Nonce': config.nonce } };
    if (method === 'POST') {
      params.headers['Content-Type'] = 'application/json';
      params.body = JSON.stringify(values);
    } else {
      Object.entries(values).forEach(([name, value]) => url.searchParams.set(name, value));
    }
    const response = await fetch(url, params);
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || messages.requestFailed);
    return data;
  }

  const hasDraft = () => selected !== '' && text.value !== savedValue;
  const canLeave = () => !hasDraft() || window.confirm(messages.unsaved);
  function setText(value) {
    savedValue = value;
    text.value = value;
  }

  function editValue(key, targetScope) {
    const fallback = isDefault() ? entries.get(key)?.source : '';
    return maps[targetScope][key] ?? (isDefault() && targetScope === 'page' ? maps.site[key] : maps.legacy[key]) ?? fallback ?? '';
  }

  function updateButtons() {
    get('text-label').textContent = isDefault() ? messages.sourceNew : messages.manual;
    get('source-mode').hidden = !isDefault();
    save.disabled = !contentReady || !hasDraft() || pending;
    save.textContent = hasDraft() ? messages.saveChanges : (isDefault() ? messages.saveText : messages.saveTranslation);
    extension.updateButtons?.();

  }

  function filterSegments() {
    const query = search.value.trim().toLocaleLowerCase();
    const visible = document.createDocumentFragment();
    for (const [key, entry] of entries) {
      if (key === selected || !query || entry.source.toLocaleLowerCase().includes(query) || entry.label.toLocaleLowerCase().includes(query)) {
        visible.append(new Option(entry.label, key));
      }
    }
    segment.replaceChildren(new Option(visible.children.length ? messages.chooseSegment : messages.noSegments, ''), visible);
    segment.disabled = !contentReady || segment.length === 1;
    segment.value = selected;
  }

  function choose(key, element) {
    if (!contentReady || key === selected) return false;
    if (!canLeave()) {
      segment.value = selected;
      return false;
    }
    select(key, element);
    filterSegments();
    return true;
  }

  function updatePublicLink() {
    const url = new URL(maps.publicUrl || publicUrl(location, language.value), home);
    get('public').href = url.href;
    const modeUrl = new URL(viewMode.href);
    modeUrl.searchParams.set('url', location.pathname);
    modeUrl.searchParams.set('locale', language.value);
    viewMode.href = modeUrl.href;
    if (returnToPage) returnToPage.href = url.href;
    extension.updatePublicLink?.(url);
  }

  function render() {
    entries.forEach(({ nodes }, key) => {
      let translation = maps.page[key] ?? maps.site[key] ?? maps.legacy[key];
      if (key === selected) {
        const draft = text.value.trim();
        translation = scope.value === 'page' ? draft || maps.site[key] || maps.legacy[key] : maps.page[key] ?? (draft || maps.legacy[key]);
      }
      nodes.forEach(({ node, kind, original }) => {
        if (kind === 'text') {
          node.nodeValue = translation ? original.replace(/^(\s*)[\s\S]*?(\s*)$/u, (_, before, after) => before + translation + after) : original;
        } else if (pageOnlyKinds.has(kind)) {
          extension.renderPageField?.(kind, node, translation || original);
        } else {
          node.setAttribute(kind, translation || original);
        }
      });
    });
  }

  function select(key, element) {
    revision += 1;
    selected = entries.has(key) ? key : '';
    get('inspector').hidden = !selected;
    if (marker) marker.style.outline = marker.previousOutline;
    marker = null;
    if (selected) {
      const entry = entries.get(selected);
      get('source').textContent = entry.source;
      get('scope-field').hidden = pageOnlyKinds.has(entry.kind);
      scope.value = !maps.page[selected] && maps.site[selected] ? 'site' : 'page';
      activeScope = scope.value;
      setText(editValue(selected, scope.value));
      marker = pageOnlyKinds.has(entry.kind) ? null : element || (entry.kind === 'text' ? entry.nodes[0].node.parentElement : entry.nodes[0].node);
      if (marker) {
        marker.previousOutline = marker.style.outline;
        marker.style.outline = '2px solid #7357ea';
      }
    } else {
      setText('');
    }
    render();
    updateButtons();
  }

  function addSegment(node, kind, original) {
    const source = normalize(original);
    if (!source || !/\p{L}/u.test(source) || encoder.encode(source).length > 12000) return;
    const key = keyOf(kind, source);
    if (!entries.has(key)) {
      const label = source.length > 74 ? source.slice(0, 74) + '…' : source;
      const labelType = extension.fieldLabel?.(kind) ?? kind;
      entries.set(key, { kind, source, label: kind === 'text' ? label : labelType + ' · ' + label, nodes: [] });
    }
    entries.get(key).nodes.push({ node, kind, original });
    const keys = nodeKeys.get(node) ?? new Map();
    keys.set(kind, key);
    nodeKeys.set(node, keys);
  }

  function legacyBatches(data, kindsToSkip) {
    const batches = [];
    let items = [];
    let bytes = 0;
    entries.forEach(({ kind, source }, key) => {
      if (data.page[key] || data.site[key] || kindsToSkip.has(kind)) return;
      const item = { kind, source };
      const size = encoder.encode(JSON.stringify(item)).length;
      if (items.length >= 120 || bytes + size >= 130000) {
        batches.push(items);
        items = [];
        bytes = 0;
      }
      items.push(item);
      bytes += size;
    });
    if (items.length) batches.push(items);
    return batches;
  }

  async function loadLanguage() {
    const checkpoint = ++lookup;
    contentReady = false;
    maps = emptyMaps();
    updatePublicLink();
    select('');
    filterSegments();
    status(messages.loadTranslations);
    try {
      const data = await request(config.strings, context());
      if (checkpoint !== lookup) return;
      maps = { ...data, legacy: {} };
      contentReady = true;
      filterSegments();
      updatePublicLink();
      render();
      status(messages.chooseText);
      updateButtons();
      if (isDefault()) return;
      void extension.loadPublished?.(checkpoint, data.publicUrl);
      for (const items of legacyBatches(data, pageOnlyKinds)) {
        if (checkpoint !== lookup) return;
        const legacy = await request(config.strings, { ...context(), lookup: items }, 'POST');
        if (checkpoint !== lookup) return;
        Object.assign(maps.legacy, legacy);
        if (selected && !hasDraft() && !maps[scope.value][selected] && legacy[selected]) setText(legacy[selected]);
        render();
        updateButtons();
      }
    } catch (error) {
      if (checkpoint === lookup) status(error.message);
    }
    updateButtons();
  }

  function selectFromClick(event, doc) {
    if (event.button !== 0) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const target = event.target;
    if (!target || !target.closest || target.closest(excluded)) return;
    const point = doc.caretPositionFromPoint?.(event.clientX, event.clientY);
    const caret = doc.caretRangeFromPoint?.(event.clientX, event.clientY);
    const candidates = [point?.offsetNode ?? caret?.startContainer, ...target.childNodes];
    for (const node of candidates) {
      if (node?.nodeType === 3 && target.contains(node)) {
        const key = nodeKeys.get(node)?.get('text');
        if (key) {
          choose(key, node.parentElement);
          return;
        }
      }
    }
    const keys = nodeKeys.get(target);
    for (const kind of config.attributes) {
      const key = keys?.get(kind);
      if (key) {
        choose(key, target);
        return;
      }
    }
  }

  const extension = window.ledtranslateEditorExtension?.({
    config, get, choose, text, language, request, status, isDefault, canLeave, hasDraft,
    render, updateButtons, setText, addSegment,
    state: () => ({ maps, entries, selected, location, contentReady, lookup, revision, pending }),
    setPending: (value) => { pending = value; }
  }) ?? {};
  const pageOnlyKinds = new Set(extension.pageOnlyKinds ?? []);

  frame.addEventListener('load', () => {
    const doc = frame.contentDocument;
    if (!location || !doc?.body || doc.URL === 'about:blank') return;
    const actual = new URL(doc.URL);
    if (doc.body.matches('.woocommerce-account,.woocommerce-order-pay,.woocommerce-order-received,.error404') ||
      actual.searchParams.get('ledtranslate_canvas') !== config.canvasNonce || !pageUrl(actual.href)) {
      status(messages.choosePage);
      frame.src = 'about:blank';
      return;
    }
    location = pageUrl(doc.URL);
    get('path').value = location.pathname + location.search;
    extension.scanPageFields?.(doc);
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const node = walker.currentNode;
      if (node.parentElement && !node.parentElement.closest(excluded)) addSegment(node, 'text', node.nodeValue);
    }
    doc.body.querySelectorAll(attributeSelector).forEach((node) => {
      if (!node.closest(excluded)) config.attributes.forEach((kind) => {
        if (node.hasAttribute(kind)) addSegment(node, kind, node.getAttribute(kind));
      });
    });
    doc.addEventListener('click', (event) => selectFromClick(event, doc), true);
    doc.addEventListener('submit', (event) => event.preventDefault(), true);
    search.disabled = entries.size === 0;
    loadLanguage();
  });

  function open(input) {
    const url = pageUrl(input);
    if (!url) { status(messages.siteUrl); return; }
    ++lookup;
    select('');
    marker = null;
    entries = new Map();
    maps = emptyMaps();
    contentReady = false;
    extension.reset?.();
    search.value = '';
    search.disabled = true;
    filterSegments();
    location = url;
    updatePublicLink();
    status(messages.loadPage);
    const canvas = new URL(url);
    canvas.searchParams.set('ledtranslate_canvas', config.canvasNonce);
    frame.src = canvas;
  }

  get('page').addEventListener('submit', (event) => {
    event.preventDefault();
    if (canLeave()) open(get('path').value.trim());
  });
  document.querySelectorAll('.lt-editor [data-page]').forEach((button) => button.addEventListener('click', () => {
    if (canLeave()) open(button.dataset.page);
  }));
  language.addEventListener('change', () => {
    if (!canLeave()) {
      language.value = selectedLanguage;
      return;
    }
    selectedLanguage = language.value;
    if (entries.size) loadLanguage();
  });
  search.addEventListener('input', filterSegments);
  segment.addEventListener('change', () => choose(segment.value));
  scope.addEventListener('change', () => {
    if (scope.value === activeScope) return;
    const draft = hasDraft() ? text.value : null;
    revision += 1;
    activeScope = scope.value;
    setText(editValue(selected, activeScope));
    if (draft !== null) text.value = draft;
    render();
    updateButtons();
  });
  text.addEventListener('input', () => { revision += 1; render(); updateButtons(); });
  text.addEventListener('keydown', (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      save.click();
    }
  });
  window.addEventListener('beforeunload', (event) => {
    if (hasDraft()) {
      event.preventDefault();
      event.returnValue = '';
    }
  });

  save.addEventListener('click', async () => {
    const entry = entries.get(selected);
    if (!entry || pending || !hasDraft()) return;
    const checkpoint = lookup;
    const savedKey = selected;
    const savedScope = scope.value;
    const translation = text.value;
    pending = true;
    updateButtons();
    status(messages.saving);
    try {
      const data = await request(config.strings, {
        ...context(), kind: entry.kind, source: entry.source, translation, scope: savedScope
      }, 'POST');
      if (checkpoint === lookup) {
        maps = { ...data, legacy: maps.legacy };
        if (selected === savedKey && scope.value === savedScope) {
          savedValue = editValue(savedKey, savedScope);
          if (text.value === translation) setText(savedValue);
        }
        render();
        if (!isDefault() && pageOnlyKinds.has(entry.kind) && !data.page[entry.kind]) void extension.loadPublished?.(checkpoint, data.publicUrl);
        status(isDefault() ? messages.textSaved : messages.translationSaved);
      }
    } catch (error) {
      if (checkpoint === lookup) status(error.message);
    } finally {
      pending = false;
      updateButtons();
    }
  });

  const sizes = [...document.querySelectorAll('.lt-editor [data-size]')];
  sizes.forEach((button) => button.addEventListener('click', () => {
    get('canvas').classList.toggle('lt-mobile', button.dataset.size === 'mobile');
    sizes.forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
  }));
  open(get('path').value);
})();
