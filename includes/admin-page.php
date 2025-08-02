<?php
// Запретить прямой доступ к файлу
if (!defined('ABSPATH')) {
    exit;
}

// Обработка сохранения настроек
if (isset($_POST['submit']) && check_admin_referer('wc_telegram_settings_save', 'wc_telegram_nonce')) {
    update_option('wc_telegram_bot_token', sanitize_text_field($_POST['wc_telegram_bot_token']));
    update_option('wc_telegram_chat_id', sanitize_text_field($_POST['wc_telegram_chat_id']));
    update_option('wc_telegram_enable_notifications', isset($_POST['wc_telegram_enable_notifications']) ? 'yes' : 'no');
    update_option('wc_telegram_delivery_data_source', sanitize_text_field($_POST['wc_telegram_delivery_data_source']));

    $statuses = isset($_POST['wc_telegram_send_on_statuses']) ? array_map('sanitize_text_field', $_POST['wc_telegram_send_on_statuses']) : array();
    update_option('wc_telegram_send_on_statuses', $statuses);

    echo '<div class="notice notice-success"><p>Настройки сохранены!</p></div>';
}

// Получение текущих настроек
$bot_token = get_option('wc_telegram_bot_token', '');
$chat_id = get_option('wc_telegram_chat_id', '');
$enable_notifications = get_option('wc_telegram_enable_notifications', 'yes');
$delivery_data_source = get_option('wc_telegram_delivery_data_source', 'shipping');
$enabled_statuses = get_option('wc_telegram_send_on_statuses', array('pending', 'processing', 'completed', 'cancelled'));

// Получение всех статусов заказов
$order_statuses = wc_get_order_statuses();
?>

<div class="wrap">
    <h1><?php _e('Настройки Telegram уведомлений', 'wc-telegram-notifications'); ?></h1>

    <form method="post" action="">
        <?php wp_nonce_field('wc_telegram_settings_save', 'wc_telegram_nonce'); ?>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="wc_telegram_enable_notifications"><?php _e('Включить уведомления', 'wc-telegram-notifications'); ?></label>
                </th>
                <td>
                    <input type="checkbox" id="wc_telegram_enable_notifications" name="wc_telegram_enable_notifications" value="yes" <?php checked($enable_notifications, 'yes'); ?> />
                    <p class="description"><?php _e('Включить отправку уведомлений в Telegram', 'wc-telegram-notifications'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="wc_telegram_bot_token"><?php _e('Токен бота Telegram', 'wc-telegram-notifications'); ?></label>
                </th>
                <td>
                    <input type="text" id="wc_telegram_bot_token" name="wc_telegram_bot_token" value="<?php echo esc_attr($bot_token); ?>" class="regular-text" />
                    <p class="description"><?php _e('Токен бота, полученный от @BotFather', 'wc-telegram-notifications'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="wc_telegram_chat_id"><?php _e('Chat ID', 'wc-telegram-notifications'); ?></label>
                </th>
                <td>
                    <input type="text" id="wc_telegram_chat_id" name="wc_telegram_chat_id" value="<?php echo esc_attr($chat_id); ?>" class="regular-text" />
                    <p class="description"><?php _e('ID чата или группы для отправки уведомлений', 'wc-telegram-notifications'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="wc_telegram_delivery_data_source"><?php _e('Источник данных доставки', 'wc-telegram-notifications'); ?></label>
                </th>
                <td>
                    <select id="wc_telegram_delivery_data_source" name="wc_telegram_delivery_data_source">
                        <option value="shipping" <?php selected($delivery_data_source, 'shipping'); ?>><?php _e('Shipping данные', 'wc-telegram-notifications'); ?></option>
                        <option value="billing" <?php selected($delivery_data_source, 'billing'); ?>><?php _e('Billing данные', 'wc-telegram-notifications'); ?></option>
                        <option value="shipping_items" <?php selected($delivery_data_source, 'shipping_items'); ?>><?php _e('Shipping Line Items (общие)', 'wc-telegram-notifications'); ?></option>
                        <option value="nova_poshta" <?php selected($delivery_data_source, 'nova_poshta'); ?>><?php _e('Нова Пошта (с названиями)', 'wc-telegram-notifications'); ?></option>
                    </select>
                    <p class="description">
                        <?php _e('Выберите источник данных для информации о доставке:', 'wc-telegram-notifications'); ?><br>
                        • <strong><?php _e('Shipping данные', 'wc-telegram-notifications'); ?></strong> - <?php _e('стандартные поля адреса доставки WooCommerce', 'wc-telegram-notifications'); ?><br>
                        • <strong><?php _e('Billing данные', 'wc-telegram-notifications'); ?></strong> - <?php _e('адрес для выставления счета', 'wc-telegram-notifications'); ?><br>
                        • <strong><?php _e('Shipping Line Items (общие)', 'wc-telegram-notifications'); ?></strong> - <?php _e('мета-данные методов доставки (показывает ID)', 'wc-telegram-notifications'); ?><br>
                        • <strong><?php _e('Нова Пошта (с названиями)', 'wc-telegram-notifications'); ?></strong> - <?php _e('использует функции плагина Нова Пошта для отображения названий городов и отделений', 'wc-telegram-notifications'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label><?php _e('Статусы для уведомлений', 'wc-telegram-notifications'); ?></label>
                </th>
                <td>
                    <fieldset>
                        <?php foreach ($order_statuses as $status_key => $status_name) : ?>
                            <?php $status_key = str_replace('wc-', '', $status_key); ?>
                            <label>
                                <input type="checkbox" name="wc_telegram_send_on_statuses[]" value="<?php echo esc_attr($status_key); ?>" <?php checked(in_array($status_key, $enabled_statuses)); ?> />
                                <?php echo esc_html($status_name); ?>
                            </label><br>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php _e('Выберите статусы заказов, при которых будут отправляться уведомления', 'wc-telegram-notifications'); ?></p>
                </td>
            </tr>
        </table>

        <p class="submit">
            <input type="submit" name="submit" class="button-primary" value="<?php _e('Сохранить настройки', 'wc-telegram-notifications'); ?>" />
            <button type="button" id="test-connection" class="button"><?php _e('Тестировать подключение', 'wc-telegram-notifications'); ?></button>
            <button type="button" id="send-test-message" class="button"><?php _e('Отправить тестовое сообщение', 'wc-telegram-notifications'); ?></button>
        </p>
    </form>

    <div id="test-results"></div>
</div>

<script>
    jQuery(document).ready(function($) {
        $('#test-connection').click(function() {
            var token = $('#wc_telegram_bot_token').val();
            var chatId = $('#wc_telegram_chat_id').val();

            if (!token) {
                alert('Пожалуйста, введите токен бота');
                return;
            }

            $.post(wcTelegramAdmin.ajaxUrl, {
                action: 'test_telegram_connection',
                token: token,
                chat_id: chatId,
                nonce: wcTelegramAdmin.testNonce
            }, function(response) {
                var resultClass = response.success ? 'notice-success' : 'notice-error';
                $('#test-results').html('<div class="notice ' + resultClass + '"><p>' + response.message + '</p></div>');
            });
        });

        $('#send-test-message').click(function() {
            var token = $('#wc_telegram_bot_token').val();
            var chatId = $('#wc_telegram_chat_id').val();

            if (!token || !chatId) {
                alert('Пожалуйста, введите токен бота и Chat ID');
                return;
            }

            // Сначала временно сохраняем настройки для тестирования
            $.post(wcTelegramAdmin.ajaxUrl, {
                action: 'save_telegram_settings_temp',
                token: token,
                chat_id: chatId,
                nonce: wcTelegramAdmin.tempNonce
            }, function() {
                // Затем отправляем тестовое сообщение
                $.post(wcTelegramAdmin.ajaxUrl, {
                    action: 'send_telegram_test_message',
                    nonce: wcTelegramAdmin.testNonce
                }, function(response) {
                    var resultClass = response.success ? 'notice-success' : 'notice-error';
                    $('#test-results').html('<div class="notice ' + resultClass + '"><p>' + response.message + '</p></div>');
                });
            });
        });
    });
</script>