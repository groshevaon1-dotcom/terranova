/* ============================================================
   Terra Nova: выдача бесплатных PDF-материалов строго на e-mail.
   Без зависимостей. Работает на /materials/ и на главной.
   ============================================================ */
(function () {
  'use strict';

  var TITLES = {
    'karta-proverki': 'Карта проверки участка',
    'zemlya-bez-torgov': 'Земля у государства без торгов от 2 500 ₽: короткий маршрут',
    '7-krasnyh-flagov': '7 красных флагов на участке, из-за которых лучше пройти мимо',
    'slovar-sokrashcheniy': 'Словарь земельных сокращений на одном листе',
    '5-shagov-torgi': '5 шагов перед первыми торгами на torgi.gov.ru',
    'chek-list-proverki': 'Чек-лист проверки участка'
  };

  var modal = null;
  var lastOpener = null;

  function ensureModal() {
    if (modal) return modal;
    var wrap = document.createElement('div');
    wrap.className = 'tn-fmodal';
    wrap.id = 'tn-free-modal';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-labelledby', 'tn-fm-title');
    wrap.hidden = true;
    wrap.innerHTML =
      '<div class="tn-fmodal__dialog">' +
        '<div class="tn-fmodal__head">' +
          '<div>' +
            '<p class="tn-fmodal__eyebrow">Бесплатный материал (PDF, 1 страница)</p>' +
            '<h3 class="tn-fmodal__title" id="tn-fm-title"></h3>' +
          '</div>' +
          '<button class="tn-fmodal__close" type="button" id="tn-fm-close" aria-label="Закрыть">&times;</button>' +
        '</div>' +
        '<form class="tn-fmodal__form" id="tn-fm-form" novalidate>' +
          '<input type="hidden" name="slug" id="tn-fm-slug" value="">' +
          '<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">' +
            '<label for="tn-fm-web">Не заполняйте это поле</label>' +
            '<input id="tn-fm-web" type="text" name="website" tabindex="-1" autocomplete="off">' +
          '</div>' +
          '<div class="tn-fmodal__field">' +
            '<label for="tn-fm-email">Ваш e-mail <span class="tn-fmodal__req">обязательно</span></label>' +
            '<input id="tn-fm-email" type="email" name="email" required autocomplete="email" placeholder="you@example.ru">' +
          '</div>' +
          '<div class="tn-fmodal__field">' +
            '<label for="tn-fm-name">Имя (по желанию)</label>' +
            '<input id="tn-fm-name" type="text" name="name" autocomplete="name" placeholder="Как к вам обращаться">' +
          '</div>' +
          '<label class="tn-fmodal__check">' +
            '<input type="checkbox" name="pdn_consent" id="tn-fm-pdn" value="1" required>' +
            '<span>Даю <a href="/soglasie/" target="_blank" rel="noopener">согласие на обработку персональных данных</a> и ознакомлен(а) с <a href="/privacy/" target="_blank" rel="noopener">политикой</a> <span class="tn-fmodal__req">обязательно</span></span>' +
          '</label>' +
          '<label class="tn-fmodal__check">' +
            '<input type="checkbox" name="marketing_consent" id="tn-fm-mkt" value="1">' +
            '<span>Хочу получать полезные разборы и новости о материалах и услугах Terra Nova (отписаться можно в один клик). Необязательно</span>' +
          '</label>' +
          '<p class="tn-fmodal__err" id="tn-fm-err" role="alert" hidden></p>' +
          '<button class="btn btn--primary tn-fmodal__submit" id="tn-fm-submit" type="submit">Получить на почту</button>' +
        '</form>' +
        '<div class="tn-fmodal__done" id="tn-fm-done" hidden>' +
          '<p class="tn-fmodal__done-title" id="tn-fm-done-title">Ссылка отправлена на почту</p>' +
          '<p class="tn-fmodal__done-sub" id="tn-fm-done-sub"></p>' +
          '<button class="btn btn--primary tn-fmodal__dl" id="tn-fm-done-close" type="button">Закрыть</button>' +
          '<p class="tn-fmodal__done-note">Ссылка в письме действует 24 часа. Если письмо не пришло, проверьте папки «Спам» и «Промоакции» или напишите на <a href="mailto:info@terranov.ru">info@terranov.ru</a>.</p>' +
        '</div>' +
      '</div>';

    document.body.appendChild(wrap);
    modal = wrap;

    var closeBtn = wrap.querySelector('#tn-fm-close');
    var doneCloseBtn = wrap.querySelector('#tn-fm-done-close');
    var form = wrap.querySelector('#tn-fm-form');
    var errEl = wrap.querySelector('#tn-fm-err');
    var submitBtn = wrap.querySelector('#tn-fm-submit');
    var doneEl = wrap.querySelector('#tn-fm-done');
    var doneTitle = wrap.querySelector('#tn-fm-done-title');
    var doneSub = wrap.querySelector('#tn-fm-done-sub');

    function close() {
      wrap.hidden = true;
      document.body.style.overflow = '';
      if (lastOpener && typeof lastOpener.focus === 'function') {
        lastOpener.focus();
      }
    }

    closeBtn.addEventListener('click', close);
    doneCloseBtn.addEventListener('click', close);
    wrap.addEventListener('click', function (e) {
      if (e.target === wrap) close();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !wrap.hidden) close();
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      errEl.hidden = true;
      errEl.textContent = '';

      var email = (wrap.querySelector('#tn-fm-email').value || '').trim();
      var name = (wrap.querySelector('#tn-fm-name').value || '').trim();
      var slug = wrap.querySelector('#tn-fm-slug').value;
      var pdn = wrap.querySelector('#tn-fm-pdn').checked;
      var mkt = wrap.querySelector('#tn-fm-mkt').checked;
      var web = wrap.querySelector('#tn-fm-web').value;

      if (!email || email.indexOf('@') < 1 || email.indexOf('.', email.indexOf('@')) < 0) {
        errEl.textContent = 'Укажите корректный адрес электронной почты.';
        errEl.hidden = false;
        wrap.querySelector('#tn-fm-email').focus();
        return;
      }
      if (!pdn) {
        errEl.textContent = 'Отметьте согласие на обработку персональных данных, чтобы получить файл.';
        errEl.hidden = false;
        wrap.querySelector('#tn-fm-pdn').focus();
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = 'Отправляем письмо...';

      fetch('/api/free-material.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          slug: slug,
          email: email,
          name: name,
          pdn_consent: pdn,
          marketing_consent: mkt,
          website: web,
          page_url: window.location.pathname || '/materials/'
        })
      })
        .then(function (r) {
          return r.json().then(function (d) { return { status: r.status, data: d }; });
        })
        .then(function (res) {
          if (!res.data || !res.data.ok) {
            throw new Error((res.data && res.data.error) || 'Не удалось отправить письмо. Попробуйте еще раз.');
          }
          var sentEmail = res.data.email || email;
          var sentTitle = res.data.title || TITLES[slug] || 'материал';
          doneTitle.textContent = 'Ссылка отправлена на ' + sentEmail;
          doneSub.textContent = 'Мы отправили PDF «' + sentTitle + '» на указанную почту. Если письма нет во входящих, проверьте папки «Спам» или «Промоакции».';
          form.hidden = true;
          doneEl.hidden = false;
          doneCloseBtn.focus();
        })
        .catch(function (err) {
          errEl.textContent = err && err.message ? err.message : 'Ошибка соединения. Попробуйте еще раз.';
          errEl.hidden = false;
        })
        .finally(function () {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Получить на почту';
        });
    });

    return wrap;
  }

  function openModal(slug, title, opener) {
    var m = ensureModal();
    lastOpener = opener || null;
    m.querySelector('#tn-fm-slug').value = slug;
    m.querySelector('#tn-fm-title').textContent = title || TITLES[slug] || 'Бесплатный материал';
    m.querySelector('#tn-fm-form').hidden = false;
    m.querySelector('#tn-fm-done').hidden = true;
    m.querySelector('#tn-fm-err').hidden = true;
    m.querySelector('#tn-fm-pdn').checked = false;
    m.querySelector('#tn-fm-mkt').checked = false;
    m.hidden = false;
    document.body.style.overflow = 'hidden';
    setTimeout(function () {
      var inp = m.querySelector('#tn-fm-email');
      if (inp) inp.focus();
    }, 30);
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-free-slug]') : null;
    if (!btn) return;
    e.preventDefault();
    var slug = btn.getAttribute('data-free-slug');
    var title = btn.getAttribute('data-free-title') || TITLES[slug] || '';
    if (slug) openModal(slug, title, btn);
  });
})();
