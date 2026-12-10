/*
 * Диалоги админки motorchk: Motorchk.confirm / Motorchk.prompt / Motorchk.alert на <dialog>.
 * Без зависимостей. Все функции возвращают Promise:
 *   Motorchk.confirm({ title, message, confirmText, cancelText, danger }) → Promise<boolean>
 *   Motorchk.prompt({ title, message, value, placeholder, confirmText, cancelText, inputType }) → Promise<string|null>
 *   Motorchk.alert({ title, message, confirmText }) → Promise<void>
 * Вместо объекта можно передать строку — это message. Тексты кнопок по умолчанию — по языку <html lang>.
 * Esc и «Отмена» — отказ. Enter нажимает кнопку в фокусе (в prompt — «ОК»).
 * При danger фокус сразу на «Отмена», чтобы случайный Enter ничего не удалил.
 * Без поддержки <dialog> — откат к window.confirm / prompt / alert.
 *
 * Формы и ссылки: атрибут data-mc-confirm="текст" (+ data-mc-confirm-title, -ok, -cancel, -danger).
 * Обычная форма — подтверждение перед отправкой; htmx-элемент — через событие htmx:confirm; ссылка — перед переходом.
 */
(() => {
  const M = (window.Motorchk = window.Motorchk || {});
  if (M.dialog && M.dialog.version) {
    return;
  }

  const isEn = /^en\b/i.test(document.documentElement.getAttribute('lang') || '');
  const T = isEn
    ? { ok: 'OK', cancel: 'Cancel', confirmTitle: 'Please confirm', label: 'Message' }
    : { ok: 'ОК', cancel: 'Отмена', confirmTitle: 'Подтвердите действие', label: 'Сообщение' };

  // Базовый вид — только там, где нет admin.css (например, inline-edit на сайте). В админке стили
  // mc-confirm / mc-modal / mc-btn даёт admin.css (в @layer, поэтому базу туда не подмешиваем).
  const BASE_CSS = [
    'dialog.mc-dialog{box-sizing:border-box;width:calc(100% - 2rem);max-width:28rem;margin:auto;padding:1.25rem;border:0;border-top:4px solid var(--color-ink,#111);background:var(--color-sheet,#fff);color:var(--color-ink,#111);font:inherit}',
    'dialog.mc-dialog::backdrop{background:rgba(17,17,17,.55)}',
    '.mc-dialog .mc-dialog__title{margin:0 0 .35rem;font-size:1.125rem;line-height:1.3}',
    '.mc-dialog .mc-dialog__text{margin:0 0 1.25rem}',
    '.mc-dialog .mc-dialog__input{display:block;box-sizing:border-box;width:100%;padding:.35rem .5rem;font:inherit}',
    '.mc-dialog .mc-dialog__actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.5rem}',
  ].join('\n');
  // Дополнения, которых нет в admin.css: переносы строк в тексте, отступ поля, красная полоса у опасных
  const EXTRA_CSS = [
    '.mc-dialog .mc-dialog__text{white-space:pre-line;overflow-wrap:anywhere}',
    '.mc-dialog .mc-dialog__input{margin:0 0 1.25rem}',
    'dialog.mc-dialog.mc-dialog--danger{border-top-color:var(--color-error,#b42318)}',
  ].join('\n');

  function injectCss() {
    if (document.querySelector('style[data-mc-dialog]')) {
      return;
    }
    const hasAdminCss = !!document.querySelector('link[rel="stylesheet"][href*="/core/assets/css/admin.css"]');
    const style = document.createElement('style');
    style.setAttribute('data-mc-dialog', '');
    style.textContent = (hasAdminCss ? '' : BASE_CSS + '\n') + EXTRA_CSS;
    (document.head || document.documentElement).appendChild(style);
  }

  function supported() {
    return typeof window.HTMLDialogElement === 'function'
      && typeof document.createElement('dialog').showModal === 'function';
  }

  function normalize(opts) {
    if (opts == null) {
      return {};
    }
    if (typeof opts === 'string' || typeof opts === 'number') {
      return { message: String(opts) };
    }
    return Object.assign({}, opts);
  }

  let seq = 0;

  function el(tag, attrs, text) {
    const node = document.createElement(tag);
    Object.keys(attrs || {}).forEach((key) => {
      if (attrs[key] !== null && attrs[key] !== undefined && attrs[key] !== false) {
        node.setAttribute(key, attrs[key] === true ? '' : String(attrs[key]));
      }
    });
    if (text !== undefined && text !== null) {
      node.textContent = String(text);
    }
    return node;
  }

  /** kind: confirm | prompt | alert. Resolves { ok, value }. */
  function open(kind, o) {
    injectCss();
    const id = 'mc-dialog-' + (++seq);
    const danger = !!o.danger;
    const title = o.title != null && String(o.title) !== '' ? String(o.title) : (kind === 'confirm' ? T.confirmTitle : '');
    const message = o.message != null ? String(o.message) : '';

    const dialog = el('dialog', {
      class: 'mc-confirm mc-dialog mc-dialog--' + kind + (danger ? ' mc-dialog--danger' : ''),
      role: kind === 'prompt' ? 'dialog' : 'alertdialog',
      'aria-labelledby': title ? id + '-title' : null,
      'aria-label': title ? null : T.label,
      'aria-describedby': message ? id + '-text' : null,
    });
    const form = el('form', { method: 'dialog' });
    if (title) {
      form.appendChild(el('h2', { class: 'mc-modal__title mc-dialog__title', id: id + '-title' }, title));
    }
    if (message) {
      form.appendChild(el('p', { class: 'mc-modal__text mc-dialog__text', id: id + '-text' }, message));
    }
    let input = null;
    if (kind === 'prompt') {
      input = el('input', {
        class: 'mc-input mc-dialog__input',
        type: o.inputType || 'text',
        placeholder: o.placeholder || null,
        'aria-label': title || message || T.label,
        autocomplete: 'off',
      });
      input.value = o.value != null ? String(o.value) : '';
      form.appendChild(input);
    }
    const actions = el('div', { class: 'mc-modal__actions mc-dialog__actions' });
    let cancel = null;
    if (kind !== 'alert') {
      cancel = el('button', { type: 'button', class: 'mc-btn', 'data-mc-dialog-cancel': true }, o.cancelText || T.cancel);
      actions.appendChild(cancel);
    }
    const ok = el('button', {
      type: 'submit',
      value: 'ok',
      class: 'mc-btn ' + (danger ? 'mc-btn--danger' : 'mc-btn--primary'),
    }, o.confirmText || T.ok);
    actions.appendChild(ok);
    form.appendChild(actions);
    dialog.appendChild(form);

    // Клавиши внутри диалога не должны доходить до горячих клавиш страницы (Ctrl+S, Delete, Esc редакторов)
    dialog.addEventListener('keydown', (event) => event.stopPropagation());
    dialog.addEventListener('keypress', (event) => event.stopPropagation());

    const opener = document.activeElement;
    return new Promise((resolve) => {
      let done = false;
      const finish = (accepted) => {
        if (done) {
          return;
        }
        done = true;
        const value = input ? input.value : undefined;
        if (dialog.open) {
          dialog.close();
        }
        dialog.remove();
        if (opener && typeof opener.focus === 'function' && document.contains(opener)) {
          try { opener.focus({ preventScroll: true }); } catch (_) { /* ignore */ }
        }
        resolve({ ok: accepted, value });
      };
      form.addEventListener('submit', (event) => {
        event.preventDefault();
        finish(true);
      });
      if (cancel) {
        cancel.addEventListener('click', () => finish(false));
      }
      dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish(kind === 'alert');
      });
      dialog.addEventListener('close', () => finish(dialog.returnValue === 'ok' || kind === 'alert'));

      document.body.appendChild(dialog);
      dialog.showModal();
      if (input) {
        input.focus();
        input.select();
      } else if (danger && cancel) {
        cancel.focus();
      } else {
        ok.focus();
      }
    });
  }

  function confirm(opts) {
    const o = normalize(opts);
    if (!supported()) {
      const text = [o.title, o.message].filter(Boolean).join('\n\n');
      return Promise.resolve(window.confirm(text));
    }
    return open('confirm', o).then((r) => r.ok);
  }

  function prompt(opts, value) {
    const o = normalize(opts);
    if (value !== undefined && o.value === undefined) {
      o.value = value;
    }
    if (!supported()) {
      const text = [o.title, o.message].filter(Boolean).join('\n\n');
      return Promise.resolve(window.prompt(text, o.value != null ? String(o.value) : ''));
    }
    return open('prompt', o).then((r) => (r.ok ? r.value : null));
  }

  function alert(opts) {
    const o = normalize(opts);
    if (!supported()) {
      window.alert([o.title, o.message].filter(Boolean).join('\n\n'));
      return Promise.resolve();
    }
    return open('alert', o).then(() => undefined);
  }

  /** Параметры подтверждения из data-mc-confirm* элемента. */
  function optionsFrom(node) {
    const d = node.dataset;
    const danger = d.mcConfirmDanger;
    return {
      message: d.mcConfirm || '',
      title: d.mcConfirmTitle || undefined,
      confirmText: d.mcConfirmOk || undefined,
      cancelText: d.mcConfirmCancel || undefined,
      danger: danger !== undefined && danger !== '0' && danger !== 'false',
    };
  }

  function isHtmx(node) {
    return ['hx-get', 'hx-post', 'hx-put', 'hx-patch', 'hx-delete', 'data-hx-get', 'data-hx-post', 'data-hx-put', 'data-hx-patch', 'data-hx-delete']
      .some((name) => node.hasAttribute(name));
  }

  const approved = new WeakSet();

  // Обычные формы (без htmx): подтверждение перед отправкой
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || isHtmx(form)) {
      return;
    }
    const submitter = event.submitter || null;
    const source = submitter && submitter.hasAttribute && submitter.hasAttribute('data-mc-confirm')
      ? submitter
      : (form.hasAttribute('data-mc-confirm') ? form : null);
    if (!source) {
      return;
    }
    if (approved.has(form)) {
      approved.delete(form);
      return;
    }
    event.preventDefault();
    confirm(optionsFrom(source)).then((yes) => {
      if (!yes) {
        return;
      }
      if (typeof form.requestSubmit !== 'function') {
        form.submit();
        return;
      }
      approved.add(form);
      try {
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
      } finally {
        approved.delete(form);
      }
    });
  });

  // htmx-элементы: своё окно вместо hx-confirm / window.confirm
  document.addEventListener('htmx:confirm', (event) => {
    const detail = event.detail || {};
    const node = detail.elt || event.target;
    if (!node || !node.hasAttribute || !node.hasAttribute('data-mc-confirm') || typeof detail.issueRequest !== 'function') {
      return;
    }
    event.preventDefault();
    confirm(optionsFrom(node)).then((yes) => {
      if (yes) {
        detail.issueRequest(true);
      }
    });
  });

  // Ссылки
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
      return;
    }
    const link = event.target && event.target.closest ? event.target.closest('a[data-mc-confirm][href]') : null;
    if (!link || isHtmx(link)) {
      return;
    }
    event.preventDefault();
    confirm(optionsFrom(link)).then((yes) => {
      if (!yes) {
        return;
      }
      if (link.target && link.target !== '_self') {
        window.open(link.href, link.target, link.rel && /noopener/.test(link.rel) ? 'noopener' : '');
      } else {
        window.location.assign(link.href);
      }
    });
  });

  M.confirm = confirm;
  M.prompt = prompt;
  M.alert = alert;
  M.dialog = { version: 1, confirm, prompt, alert };
})();
