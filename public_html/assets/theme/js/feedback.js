(function () {
    'use strict';
    var form = document.getElementById('feedbackForm');
    if (!form) return;
    if (new URLSearchParams(location.search).get('topic') === 'news') form.elements.topic.value = 'news';
    var image = document.getElementById('feedbackCaptcha');
    var refresh = document.getElementById('feedbackCaptchaRefresh');
    var result = document.getElementById('feedbackResult');
    var submit = form.querySelector('[type="submit"]');
    var fileName = document.getElementById('feedbackFileName');
    var fileHint = fileName.textContent;
    var file = form.elements.attachment;

    function refreshCaptcha() {
        var url = new URL(form.action);
        url.searchParams.set('t', Date.now());
        image.src = url.href;
        form.elements.captcha.value = '';
    }

    refresh.addEventListener('click', refreshCaptcha);
    file.addEventListener('change', function () {
        fileName.textContent = file.files.length ? file.files[0].name : fileHint;
    });
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        submit.disabled = true;
        refresh.disabled = true;
        result.dataset.success = 'false';
        result.textContent = 'Отправляем сообщение…';
        try {
            var response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
            var data = await response.json();
            result.dataset.success = String(data.success === true);
            result.textContent = data.message;
            if (data.success) {
                form.reset();
                fileName.textContent = fileHint;
            }
        } catch (_) {
            result.textContent = 'Не удалось отправить сообщение. Попробуйте ещё раз или напишите на почту.';
        } finally {
            refreshCaptcha();
            submit.disabled = false;
            refresh.disabled = false;
        }
    });
})();
