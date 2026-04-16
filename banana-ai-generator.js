document.addEventListener('DOMContentLoaded', function () {
    const submitButton = document.getElementById('banana-ai-submit');
    const promptInput = document.getElementById('banana-ai-prompt');
    const imageInput = document.getElementById('banana-ai-image');
    const sizeInput = document.getElementById('banana-ai-image-size');
    const statusBox = document.getElementById('banana-ai-status');
    const resultBox = document.getElementById('banana-ai-result');

    if (!submitButton) {
        return;
    }

    submitButton.addEventListener('click', async function () {
        const prompt = promptInput.value.trim();

        if (!prompt) {
            statusBox.textContent = 'Введите prompt.';
            return;
        }

        submitButton.disabled = true;
        statusBox.textContent = 'Отправляю задачу...';
        resultBox.innerHTML = '';

        const formData = new FormData();
        formData.append('action', 'banana_ai_generate');
        formData.append('nonce', bananaAiConfig.nonce);
        formData.append('prompt', prompt);
        formData.append('image_size', sizeInput.value);

        if (imageInput.files.length > 0) {
    if (imageInput.files.length > 8) {
        statusBox.textContent = 'Можно прикрепить максимум 8 фото.';
        submitButton.disabled = false;
        return;
    }

    for (let i = 0; i < imageInput.files.length; i++) {
        formData.append('images[]', imageInput.files[i]);
    }
}

        try {
            const response = await fetch(bananaAiConfig.ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const json = await response.json();

            if (!json.success) {
                statusBox.textContent = 'Ошибка: ' + (json.data?.message || 'unknown error');

if (json.data?.raw) {
    resultBox.innerHTML = '<pre>' + JSON.stringify(json.data.raw, null, 2) + '</pre>';
}
                submitButton.disabled = false;
                return;
            }

            const taskId = json.data.taskId;

            statusBox.textContent = 'Задача создана. Жду результат...';
            pollTaskStatus(taskId);

        } catch (error) {
            statusBox.textContent = 'Ошибка запроса: ' + error.message;
            submitButton.disabled = false;
        }
    });

    async function pollTaskStatus(taskId) {
        let attempts = 0;
        const maxAttempts = 60;

        const interval = setInterval(async function () {
            attempts++;

            const formData = new FormData();
            formData.append('action', 'banana_ai_check_status');
            formData.append('nonce', bananaAiConfig.nonce);
            formData.append('taskId', taskId);

            try {
                const response = await fetch(bananaAiConfig.ajaxUrl, {
                    method: 'POST',
                    body: formData
                });

                const json = await response.json();

                if (!json.success) {
                    statusBox.textContent = 'Пока нет результата...';
                    return;
                }

                const task = json.data;

                if (task.status === 'completed') {
                    clearInterval(interval);

                    statusBox.textContent = 'Готово!';
                    resultBox.innerHTML = `
                        <img src="${escapeHtml(task.result_image_url)}" alt="Generated image">
                        <p>
                            <a href="${escapeHtml(task.result_image_url)}" target="_blank" rel="noopener">
                                Открыть изображение
                            </a>
                        </p>
                    `;

                    submitButton.disabled = false;
                    return;
                }

                if (task.status === 'failed') {
                    clearInterval(interval);
                    statusBox.textContent = 'Генерация не удалась: ' + (task.message || '');
                    submitButton.disabled = false;
                    return;
                }

                statusBox.textContent = `Генерация в процессе... попытка ${attempts}/${maxAttempts}`;

                if (attempts >= maxAttempts) {
                    clearInterval(interval);
                    statusBox.textContent = 'Результат не пришёл. Попробуйте позже.';
                    submitButton.disabled = false;
                }

            } catch (error) {
                clearInterval(interval);
                statusBox.textContent = 'Ошибка проверки статуса: ' + error.message;
                submitButton.disabled = false;
            }
        }, 3000);
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
});