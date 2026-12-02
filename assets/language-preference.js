(() => {
  const settings = document.getElementById('lt-language-preference')?.dataset.settings;
  if (!settings) return;
  const config = JSON.parse(settings);
  if (!config.suggest && !config.remember) return;

  const sourceCode = 'nl';
  const sessionKey = config.cookie + '_session';
  const homeOrigin = new URL(config.home, window.location.href).origin;
  const primaryTag = (tag) => tag.toLowerCase().split('-')[0];

  function savedChoice() {
    if (config.remember) {
      const prefix = config.cookie + '=';
      const cookie = document.cookie.split(';').map((part) => part.trim()).find((part) => part.startsWith(prefix));
      const code = cookie?.slice(prefix.length);
      if (code && Object.hasOwn(config.languages, code)) return code;
    }
    try {
      const code = sessionStorage.getItem(sessionKey);
      return code && Object.hasOwn(config.languages, code) ? code : '';
    } catch {
      return '';
    }
  }

  function rememberChoice(code) {
    if (config.remember) {
      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = config.cookie + '=' + code + '; Max-Age=' + (config.days * 86400)
        + '; Path=' + config.cookiePath + '; SameSite=Lax' + secure;
    }
    if (!config.remember || savedChoice() !== code) {
      try { sessionStorage.setItem(sessionKey, code); } catch { /* Direct links still work when storage is unavailable. */ }
    }
  }

  function preferredLanguage() {
    const available = Object.keys(config.links);
    const preferred = navigator.languages?.length ? navigator.languages : [navigator.language];
    for (const value of preferred) {
      if (!value) continue;
      const tag = value.toLowerCase().replace(/_/g, '-');
      const exact = available.find((code) => config.languages[code].tag.toLowerCase() === tag);
      if (exact) return exact;
      const regional = available.find((code) => primaryTag(config.languages[code].tag) === primaryTag(tag));
      if (regional) return regional;
    }
    return '';
  }

  function destination(code) {
    if (!Object.hasOwn(config.links, code)) return null;
    const url = new URL(config.links[code], window.location.href);
    if (url.origin !== window.location.origin && url.origin !== homeOrigin && url.origin !== config.origins?.[code]) return null;
    url.hash = window.location.hash;
    return url;
  }

  function append(parent, tag, text = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    parent.append(element);
    return element;
  }

  function showSuggestion(code, url) {
    const messages = {
      en: ['This site is also available in %s.', 'Switch to %s', 'Keep %s'],
      nl: ['Deze site is ook beschikbaar in het %s.', 'Gebruik %s', '%s houden'],
      fr: ['Ce site est aussi disponible en %s.', 'Passer en %s', 'Rester en %s'],
      de: ['Diese Website ist auch auf %s verfügbar.', 'Zu %s wechseln', 'Bei %s bleiben'],
      es: ['Este sitio también está disponible en %s.', 'Cambiar a %s', 'Seguir en %s'],
      it: ['Questo sito è disponibile anche in %s.', 'Passa a %s', 'Mantieni %s'],
      pt: ['Este site também está disponível em %s.', 'Mudar para %s', 'Manter %s'],
      pl: ['Ta witryna jest też dostępna w języku %s.', 'Zmień język na %s', 'Zostań przy języku %s'],
      ja: ['このサイトは%sでもご利用いただけます。', '%sに切り替える', '%sのままにする'],
      ko: ['이 사이트는 %s로도 이용할 수 있습니다.', '%s로 전환', '%s 유지'],
      zh: ['此网站也提供%s版本。', '切换至%s', '继续使用%s'],
      'zh-hant': ['此網站也提供%s版本。', '切換至%s', '繼續使用%s'],
    };
    const currentTag = config.languages[config.current].tag;
    const messageKey = /^zh-(?:hant|tw|hk|mo)(?:-|$)/i.test(currentTag) ? 'zh-hant' : primaryTag(currentTag);
    const interfaceTag = messages[messageKey] ? currentTag : 'en';
    const [headline, accept, decline] = messages[messageKey] || messages.en;
    const offeredLanguage = languageName(code, interfaceTag);
    const pageLanguage = languageName(config.current, interfaceTag);
    const withLanguage = (text, name) => text.replace('%s', () => name);
    const card = append(document.body, 'aside');
    card.className = 'lt-language-suggestion';
    card.setAttribute('aria-labelledby', 'lt-language-suggestion-title');
    card.setAttribute('lang', interfaceTag);
    const title = append(card, 'p', withLanguage(headline, offeredLanguage));
    title.id = 'lt-language-suggestion-title';
    const actions = append(card, 'div');
    actions.className = 'lt-language-suggestion-actions';
    const link = append(actions, 'a', withLanguage(accept, offeredLanguage));
    link.href = url.href;
    link.dataset.ledtranslateChoice = code;
    const dismiss = append(actions, 'button', withLanguage(decline, pageLanguage));
    dismiss.type = 'button';
    dismiss.addEventListener('click', () => {
      rememberChoice(config.current);
      card.remove();
    });
  }

  function languageName(code, interfaceTag) {
    const { tag, name } = config.languages[code];
    const primary = primaryTag(tag);
    const hasVariants = Object.values(config.languages).filter((entry) => primaryTag(entry.tag) === primary).length > 1;
    if (hasVariants) return name;
    try {
      return new Intl.DisplayNames([interfaceTag], { type: 'language', fallback: 'none' }).of(primary) || name;
    } catch {
      return name;
    }
  }

  function start() {
    document.addEventListener('click', (event) => {
      if (event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
      const link = event.target.closest?.('a[data-ledtranslate-choice]');
      const code = link?.dataset.ledtranslateChoice;
      if (code && Object.hasOwn(config.languages, code)) rememberChoice(code);
    });

    if (!config.path || config.path !== window.location.pathname || !Object.hasOwn(config.languages, config.current)) return;
    const latest = savedChoice();
    if (latest) {
      if (config.remember && config.homepage && config.current === sourceCode && latest !== sourceCode) {
        const url = destination(latest);
        if (url && url.href !== window.location.href) window.location.replace(url.href);
      }
      return;
    }
    if (!config.suggest) return;
    const browser = preferredLanguage();
    const url = browser && browser !== config.current ? destination(browser) : null;
    if (url) showSuggestion(browser, url);
    window.addEventListener('pageshow', (event) => {
      if (event.persisted && savedChoice()) document.querySelector('.lt-language-suggestion')?.remove();
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
