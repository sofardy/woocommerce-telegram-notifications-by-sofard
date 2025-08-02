/**
 * Скрипты для админки плагина WooCommerce Telegram Notifications
 */

jQuery(document).ready(function ($) {

    // Обработчик тестирования подключения к Telegram
    $('#test-telegram-connection').on('click', function (e) {
        e.preventDefault();

        var $button = $(this);
        var $result = $('#telegram-test-result');

        // Получить текущие значения из формы
        var token = $('#wc_telegram_bot_token').val().trim();
        var chatId = $('#wc_telegram_chat_id').val().trim();

        // Проверить заполнение обязательных полей
        if (!token) {
            showTestResult('error', 'Пожалуйста, введите токен бота');
            return;
        }

        if (!chatId) {
            showTestResult('error', 'Пожалуйста, введите Chat ID');
            return;
        }

        // Заблокировать кнопку на время тестирования
        $button.prop('disabled', true).text('Проверяем...');
        $result.hide();

        // Временно сохранить настройки для тестирования
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'save_telegram_settings_temp',
                token: token,
                chat_id: chatId,
                nonce: wcTelegramAdmin.tempNonce
            },
            success: function (response) {
                if (response.success) {
                    // Теперь тестировать подключение
                    testTelegramConnection($button, $result);
                } else {
                    showTestResult('error', 'Ошибка сохранения настроек: ' + (response.data || 'Неизвестная ошибка'));
                    $button.prop('disabled', false).text('Проверить подключение');
                }
            },
            error: function (xhr, status, error) {
                showTestResult('error', 'Ошибка соединения: ' + error);
                $button.prop('disabled', false).text('Проверить подключение');
            }
        });
    });

    /**
     * Тестирование подключения к Telegram API
     */
    function testTelegramConnection($button, $result) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'test_telegram_connection',
                nonce: wcTelegramAdmin.testNonce
            },
            success: function (response) {
                if (response.success) {
                    showTestResult('success', response.message || 'Подключение успешно!');

                    // Если подключение успешно, отправить тестовое сообщение
                    setTimeout(function () {
                        sendTestMessage($button, $result);
                    }, 1000);

                } else {
                    showTestResult('error', response.message || 'Ошибка подключения');
                    $button.prop('disabled', false).text('Проверить подключение');
                }
            },
            error: function (xhr, status, error) {
                showTestResult('error', 'Ошибка соединения: ' + error);
                $button.prop('disabled', false).text('Проверить подключение');
            }
        });
    }

    /**
     * Отправить тестовое сообщение
     */
    function sendTestMessage($button, $result) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'send_telegram_test_message',
                nonce: wcTelegramAdmin.testNonce
            },
            success: function (response) {
                if (response.success) {
                    showTestResult('success', 'Тестовое сообщение отправлено успешно! Проверьте ваш Telegram чат.');
                } else {
                    showTestResult('error', 'Ошибка отправки тестового сообщения: ' + (response.message || 'Неизвестная ошибка'));
                }
            },
            error: function (xhr, status, error) {
                showTestResult('error', 'Ошибка отправки тестового сообщения: ' + error);
            },
            complete: function () {
                $button.prop('disabled', false).text('Проверить подключение');
            }
        });
    }

    /**
     * Показать результат тестирования
     */
    function showTestResult(type, message) {
        var $result = $('#telegram-test-result');
        var cssClass = type === 'success' ? 'notice-success' : 'notice-error';
        var icon = type === 'success' ? '✅' : '❌';

        $result.html(
            '<div class="notice ' + cssClass + '">' +
            '<p>' + icon + ' ' + message + '</p>' +
            '</div>'
        ).show();

        // Прокрутить к результату
        $('html, body').animate({
            scrollTop: $result.offset().top - 100
        }, 500);
    }

    // Валидация формы при отправке
    $('form').on('submit', function (e) {
        var token = $('#wc_telegram_bot_token').val().trim();
        var chatId = $('#wc_telegram_chat_id').val().trim();
        var enabled = $('#wc_telegram_enable_notifications').is(':checked');

        // Если уведомления включены, проверить обязательные поля
        if (enabled) {
            if (!token) {
                alert('Пожалуйста, введите токен бота');
                $('#wc_telegram_bot_token').focus();
                e.preventDefault();
                return false;
            }

            if (!chatId) {
                alert('Пожалуйста, введите Chat ID');
                $('#wc_telegram_chat_id').focus();
                e.preventDefault();
                return false;
            }

            // Проверить формат токена
            var tokenPattern = /^\d+:[A-Za-z0-9_-]+$/;
            if (!tokenPattern.test(token)) {
                alert('Неверный формат токена бота. Правильный формат: 1234567890:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA');
                $('#wc_telegram_bot_token').focus();
                e.preventDefault();
                return false;
            }

            // Проверить формат Chat ID
            var chatIdPattern = /^-?\d+$/;
            if (!chatIdPattern.test(chatId)) {
                alert('Неверный формат Chat ID. Должен содержать только цифры, для групп может начинаться с -');
                $('#wc_telegram_chat_id').focus();
                e.preventDefault();
                return false;
            }
        }

        return true;
    });

    // Автоматическая валидация при вводе
    $('#wc_telegram_bot_token').on('blur', function () {
        var token = $(this).val().trim();
        if (token && !/^\d+:[A-Za-z0-9_-]+$/.test(token)) {
            $(this).css('border-color', '#d63638');
            if (!$(this).next('.validation-error').length) {
                $(this).after('<p class="validation-error" style="color: #d63638; font-size: 13px; margin-top: 5px;">Неверный формат токена</p>');
            }
        } else {
            $(this).css('border-color', '');
            $(this).next('.validation-error').remove();
        }
    });

    $('#wc_telegram_chat_id').on('blur', function () {
        var chatId = $(this).val().trim();
        if (chatId && !/^-?\d+$/.test(chatId)) {
            $(this).css('border-color', '#d63638');
            if (!$(this).next('.validation-error').length) {
                $(this).after('<p class="validation-error" style="color: #d63638; font-size: 13px; margin-top: 5px;">Неверный формат Chat ID</p>');
            }
        } else {
            $(this).css('border-color', '');
            $(this).next('.validation-error').remove();
        }
    });

    // Переключение состояния полей в зависимости от чекбокса "Включить уведомления"
    $('#wc_telegram_enable_notifications').on('change', function () {
        var isEnabled = $(this).is(':checked');
        var $fields = $('#wc_telegram_bot_token, #wc_telegram_chat_id');
        var $testButton = $('#test-telegram-connection');

        if (isEnabled) {
            $fields.prop('disabled', false);
            $testButton.prop('disabled', false);
        } else {
            $fields.prop('disabled', true);
            $testButton.prop('disabled', true);
            $('#telegram-test-result').hide();
        }
    }).trigger('change'); // Вызвать при загрузке страницы

});

// Глобальные переменные для nonce
var wcTelegramAdmin = wcTelegramAdmin || {};
