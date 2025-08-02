<?php

/**
 * Plugin Name: WooCommerce Telegram Notifications
 * Plugin URI: https://github.com/sofardy/woocommerce-telegram-notifications-by-sofard
 * Description: Отправляет уведомления о заказах WooCommerce в Telegram группу
 * Version: 1.0.0
 * Author: Sofard
 * Author URI: https://github.com/sofardy/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wc-telegram-notifications
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.3
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 * GitHub Plugin URI: https://github.com/sofardy/woocommerce-telegram-notifications-by-sofard
 * GitHub Branch: main
 */
if (! function_exists('github_plugin_updater_woocommerce_telegram_notifications')) {
    add_action('init', 'github_plugin_updater_woocommerce_telegram_notifications');
    function github_plugin_updater_woocommerce_telegram_notifications()
    {
        if (is_admin() && class_exists('Puc_v4_Factory')) {
            $myUpdateChecker = Puc_v4_Factory::buildUpdateChecker(
                'https://github.com/sofardy/woocommerce-telegram-notifications-by-sofard/',
                __FILE__,
                'woocommerce-telegram-notifications-by-sofard'
            );
            // Если приватный репозиторий, можно добавить токен:
            // $myUpdateChecker->setAuthentication('your_github_token');
        }
    }
}

// Запретить прямой доступ к файлу
if (!defined('ABSPATH')) {
    exit;
}

// Проверить, активен ли WooCommerce
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    return;
}

// Определить константы плагина
define('WC_TELEGRAM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WC_TELEGRAM_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WC_TELEGRAM_PLUGIN_VERSION', '1.0.0');

/**
 * Основной класс плагина
 */
class WC_Telegram_Notifications
{

    /**
     * Единственный экземпляр класса
     */
    private static $instance = null;

    /**
     * Получить единственный экземпляр класса
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Конструктор
     */
    private function __construct()
    {
        $this->init();
    }

    /**
     * Инициализация плагина
     */
    public function init()
    {
        // Загрузить переводы
        add_action('plugins_loaded', array($this, 'load_textdomain'));

        // Подключить хуки
        add_action('init', array($this, 'setup_hooks'));

        // Хук активации плагина
        register_activation_hook(__FILE__, array($this, 'activate'));

        // Хук деактивации плагина
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Подключить админку
        if (is_admin()) {
            $this->admin_init();
        }
    }

    /**
     * Загрузить переводы
     */
    public function load_textdomain()
    {
        load_plugin_textdomain('wc-telegram-notifications', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    /**
     * Настройка хуков
     */
    public function setup_hooks()
    {
        // Используем более поздний хук для новых заказов с приоритетом 20
        add_action('woocommerce_checkout_order_processed', array($this, 'send_new_order_notification'), 20, 1);

        // Дополнительный хук для заказов из админки
        add_action('woocommerce_new_order', array($this, 'send_new_order_notification'), 20, 1);

        // Хук после полного сохранения заказа
        add_action('woocommerce_order_status_pending', array($this, 'send_new_order_notification_fallback'), 10, 1);

        // Хук при изменении статуса заказа
        add_action('woocommerce_order_status_changed', array($this, 'update_order_notification'), 10, 4);

        // Хук при обновлении заказа из админки
        add_action('woocommerce_checkout_update_order_meta', array($this, 'save_order_meta'), 10, 1);

        // Добавляем хуки для отложенных уведомлений
        add_action('wc_telegram_delayed_notification', array($this, 'send_delayed_new_order_notification'), 10, 1);
        add_action('wc_telegram_delayed_notification_retry', array($this, 'send_delayed_new_order_notification'), 10, 1);

        // Добавим хук для отладки
        add_action('init', array($this, 'debug_hooks'));
    }

    /**
     * Инициализация админки
     */
    public function admin_init()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
    }

    /**
     * Активация плагина
     */
    public function activate()
    {
        // Создать опции по умолчанию
        add_option('wc_telegram_bot_token', '');
        add_option('wc_telegram_chat_id', '');
        add_option('wc_telegram_enable_notifications', 'yes');
        add_option('wc_telegram_send_on_statuses', array('pending', 'processing', 'completed', 'cancelled'));
        add_option('wc_telegram_delivery_data_source', 'shipping'); // По умолчанию shipping данные
    }

    /**
     * Деактивация плагина
     */
    public function deactivate()
    {
        // Очистить кэш, если необходимо
        wp_clear_scheduled_hook('wc_telegram_cleanup');
    }

    /**
     * Добавить меню в админке
     */
    public function add_admin_menu()
    {
        add_submenu_page(
            'woocommerce',
            __('Telegram Уведомления', 'wc-telegram-notifications'),
            __('Telegram Уведомления', 'wc-telegram-notifications'),
            'manage_woocommerce',
            'wc-telegram-settings',
            array($this, 'admin_page')
        );
    }

    /**
     * Зарегистрировать настройки
     */
    public function register_settings()
    {
        register_setting('wc_telegram_settings', 'wc_telegram_bot_token');
        register_setting('wc_telegram_settings', 'wc_telegram_chat_id');
        register_setting('wc_telegram_settings', 'wc_telegram_enable_notifications');
        register_setting('wc_telegram_settings', 'wc_telegram_send_on_statuses');
        register_setting('wc_telegram_settings', 'wc_telegram_delivery_data_source');
    }

    /**
     * Подключить скрипты админки
     */
    public function admin_scripts($hook)
    {
        if ('woocommerce_page_wc-telegram-settings' === $hook) {
            wp_enqueue_script('wc-telegram-admin', WC_TELEGRAM_PLUGIN_URL . 'assets/admin.js', array('jquery'), WC_TELEGRAM_PLUGIN_VERSION, true);
            wp_enqueue_style('wc-telegram-admin', WC_TELEGRAM_PLUGIN_URL . 'assets/admin.css', array(), WC_TELEGRAM_PLUGIN_VERSION);

            // Передать nonce значения в JavaScript
            wp_localize_script('wc-telegram-admin', 'wcTelegramAdmin', array(
                'testNonce' => wp_create_nonce('wc_telegram_test'),
                'tempNonce' => wp_create_nonce('wc_telegram_temp'),
                'ajaxUrl' => admin_url('admin-ajax.php')
            ));
        }
    }

    /**
     * Страница настроек в админке
     */
    public function admin_page()
    {
        include WC_TELEGRAM_PLUGIN_PATH . 'includes/admin-page.php';
    }

    /**
     * Отладка хуков
     */
    public function debug_hooks()
    {
        if (get_option('wc_telegram_enable_notifications') === 'yes') {
            // error_log('WC Telegram: Плагин инициализирован, хуки установлены');
        }
    }

    /**
     * Отправить уведомление о новом заказе
     */
    public function send_new_order_notification($order_id)
    {
        // error_log('WC Telegram: send_new_order_notification вызван для заказа #' . $order_id);

        // Увеличиваем задержку до 15 секунд для лучшего сохранения товаров
        if (!wp_next_scheduled('wc_telegram_delayed_notification', array($order_id))) {
            wp_schedule_single_event(time() + 15, 'wc_telegram_delayed_notification', array($order_id));
        }
    }

    /**
     * Дополнительный хук для заказов со статусом pending
     */
    public function send_new_order_notification_fallback($order_id)
    {
        // error_log('WC Telegram: send_new_order_notification_fallback вызван для заказа #' . $order_id);

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Проверить, не отправляли ли уже уведомление
        $existing_message_id = $order->get_meta('_telegram_message_id');
        if (!empty($existing_message_id)) {
            return;
        }

        // Проверить товары сразу
        $items = $order->get_items();
        if (!empty($items)) {
            // Если товары есть, отправляем сразу
            $this->send_delayed_new_order_notification($order_id);
        } else {
            // Если товаров нет, планируем с задержкой
            if (!wp_next_scheduled('wc_telegram_delayed_notification', array($order_id))) {
                wp_schedule_single_event(time() + 10, 'wc_telegram_delayed_notification', array($order_id));
            }
        }
    }

    /**
     * Отправить отложенное уведомление о новом заказе
     */
    public function send_delayed_new_order_notification($order_id)
    {
        // error_log('WC Telegram: send_delayed_new_order_notification вызван для заказа #' . $order_id);

        $order = wc_get_order($order_id);
        if (!$order) {
            // error_log('WC Telegram: Заказ #' . $order_id . ' не найден');
            return;
        }

        // Проверить, не отправляли ли уже уведомление для этого заказа
        $existing_message_id = $order->get_meta('_telegram_message_id');
        if (!empty($existing_message_id)) {
            // error_log('WC Telegram: Уведомление для заказа #' . $order_id . ' уже было отправлено');
            return;
        }

        // Проверить, включены ли уведомления
        $enabled = get_option('wc_telegram_enable_notifications', 'yes');
        if ($enabled !== 'yes') {
            // error_log('WC Telegram: Уведомления отключены');
            return;
        }

        // Проверить, нужно ли отправлять уведомления для этого статуса
        $order_status = $order->get_status();
        $enabled_statuses = get_option('wc_telegram_send_on_statuses', array('pending', 'processing', 'completed', 'cancelled'));

        // error_log('WC Telegram: Статус заказа: ' . $order_status . ', Включенные статусы: ' . print_r($enabled_statuses, true));

        if (!in_array($order_status, $enabled_statuses)) {
            // error_log('WC Telegram: Статус ' . $order_status . ' не включен для уведомлений');
            return;
        }

        // Принудительно перезагружаем заказ из базы данных
        clean_post_cache($order_id);
        $order = wc_get_order($order_id);

        // Дополнительная проверка товаров
        $items = $order->get_items();
        if (empty($items)) {
            // error_log('WC Telegram: Товары все еще пустые, пытаемся еще раз через 20 секунд');

            // Проверяем, не превысили ли мы максимальное количество попыток
            $retry_count = $order->get_meta('_telegram_retry_count');
            if (empty($retry_count)) {
                $retry_count = 0;
            }

            if ($retry_count < 3) { // Максимум 3 попытки
                $order->update_meta_data("_telegram_retry_count", $retry_count + 1);
                $order->save_meta_data();

                if (!wp_next_scheduled('wc_telegram_delayed_notification_retry', array($order_id))) {
                    wp_schedule_single_event(time() + 20, 'wc_telegram_delayed_notification_retry', array($order_id));
                }
            } else {
                // error_log('WC Telegram: Превышено количество попыток для заказа #' . $order_id);
                // Отправляем уведомление без товаров
                $message = $this->format_order_message($order, true);
                $message_id = $this->send_telegram_message($message);

                if ($message_id) {
                    $order->update_meta_data('_telegram_message_id', $message_id);
                    $order->save_meta_data();
                }
            }
            return;
        }

        $message = $this->format_order_message($order, true);
        $message_id = $this->send_telegram_message($message);

        if ($message_id) {
            // Сохранить ID сообщения в мета-поле заказа
            $order->update_meta_data('_telegram_message_id', $message_id);
            $order->delete_meta_data('_telegram_retry_count'); // Очищаем счетчик попыток
            $order->save_meta_data();
            // error_log('WC Telegram: Сообщение отправлено, ID: ' . $message_id);
        } else {
            // error_log('WC Telegram: Ошибка отправки сообщения для заказа #' . $order_id);
        }
    }

    /**
     * Обновить уведомление при изменении статуса заказа
     */
    public function update_order_notification($order_id, $old_status, $new_status, $order)
    {
        // error_log('WC Telegram: update_order_notification вызван для заказа #' . $order_id . ' от ' . $old_status . ' к ' . $new_status);

        // Проверить, включены ли уведомления
        $enabled = get_option('wc_telegram_enable_notifications', 'yes');
        if ($enabled !== 'yes') {
            // error_log('WC Telegram: Уведомления отключены');
            return;
        }

        // Проверить, нужно ли отправлять уведомления для этого статуса
        $enabled_statuses = get_option('wc_telegram_send_on_statuses', array('pending', 'processing', 'completed', 'cancelled'));

        // error_log('WC Telegram: Новый статус: ' . $new_status . ', Включенные статусы: ' . print_r($enabled_statuses, true));

        if (!in_array($new_status, $enabled_statuses)) {
            // error_log('WC Telegram: Статус ' . $new_status . ' не включен для уведомлений');
            return;
        }

        $message_id = $order->get_meta('_telegram_message_id');
        $message = $this->format_order_message($order, false, $old_status, $new_status);
        // error_log('WC Telegram: Форматированное сообщение: ' . $message);

        // error_log('WC Telegram: Message ID из базы: ' . ($message_id ? $message_id : 'НЕТ'));

        if ($message_id) {
            // Обновить существующее сообщение
            // error_log('WC Telegram: Пытаемся обновить существующее сообщение');
            $updated = $this->edit_telegram_message($message_id, $message);
            if ($updated) {
                // error_log('WC Telegram: Сообщение обновлено успешно');
            } else {
                // error_log('WC Telegram: Ошибка обновления сообщения');
            }
        } else {
            // Отправить новое сообщение, если старого нет
            // error_log('WC Telegram: Отправляем новое сообщение, так как старого нет');
            $new_message_id = $this->send_telegram_message($message);
            if ($new_message_id) {
                $order->update_meta_data('_telegram_message_id', $new_message_id);
                $order->save_meta_data();
                // error_log('WC Telegram: Новое сообщение отправлено, ID: ' . $new_message_id);
            } else {
                // error_log('WC Telegram: Ошибка отправки нового сообщения');
            }
        }
    }

    /**
     * Сохранить мета-данные заказа
     */
    public function save_order_meta($order_id)
    {
        // Дополнительная обработка при сохранении заказа, если нужна
    }

    /**
     * Безопасное форматирование цены для Telegram
     */
    public function format_price_for_telegram($price)
    {
        // Получить настройки валюты WooCommerce
        $currency_symbol = get_woocommerce_currency_symbol();
        $currency_pos = get_option('woocommerce_currency_pos');
        $decimal_separator = wc_get_price_decimal_separator();
        $thousand_separator = wc_get_price_thousand_separator();
        $decimals = wc_get_price_decimals();

        // Форматировать число
        $formatted_price = number_format(
            floatval($price),
            $decimals,
            $decimal_separator,
            $thousand_separator
        );

        // Добавить символ валюты в зависимости от настроек
        switch ($currency_pos) {
            case 'left':
                return $currency_symbol . $formatted_price;
            case 'right':
                return $formatted_price . $currency_symbol;
            case 'left_space':
                return $currency_symbol . ' ' . $formatted_price;
            case 'right_space':
                return $formatted_price . ' ' . $currency_symbol;
            default:
                return $formatted_price . ' ' . $currency_symbol;
        }
    }

    /**
     * Очистка сообщения от проблемных HTML тегов для Telegram
     */
    public function sanitize_message_for_telegram($message)
    {
        // Декодировать HTML-сущности
        $message = html_entity_decode($message, ENT_QUOTES, 'UTF-8');

        // ПОЛНАЯ ОЧИСТКА ОТ HTML - УБИРАЕМ ВСЕ ТЕГИ КРОМЕ БАЗОВЫХ
        // Разрешённые теги только: b, i, u, s, a, code, pre
        $allowed_tags = '<b><i><u><s><a><code><pre>';

        // Убираем ВСЕ остальные теги включая span
        $message = strip_tags($message, $allowed_tags);

        // Очищаем атрибуты ссылок, оставляем только href
        $message = preg_replace('/<a\s+[^>]*href=(["\'])([^"\']*?)\1[^>]*>/i', '<a href="$2">', $message);

        // Убираем пустые теги
        $message = preg_replace('/<[^>]*><\/[^>]*>/', '', $message);

        return $message;
    }

    /**
     * Форматировать сообщение о заказе
     */
    public function format_order_message($order, $is_new = true, $old_status = '', $new_status = '')
    {
        // Определяем язык для уведомления (по умолчанию язык сайта)
        $locale = get_locale();
        // Можно добавить опцию для отдельного выбора языка уведомлений, если нужно
        switch ($locale) {
            case 'uk':
            case 'uk_UA':
                $lang = 'uk';
                break;
            case 'en':
            case 'en_US':
                $lang = 'en';
                break;
            default:
                $lang = 'ru';
        }

        // Тексты для разных языков
        $texts = array(
            'ru' => array(
                'new_order' => "🆕 <b>НОВЫЙ ЗАКАЗ</b> <a href=\"%s\">#%d</a>\n\n",
                'order_update' => "🔄 <b>ОБНОВЛЕНИЕ ЗАКАЗА</b> <a href=\"%s\">#%d</a>\nСтатус изменен: %s → %s\n\n",
                'date' => "📅 <b>Дата:</b> %s\n",
                'status' => "📊 <b>Статус:</b> %s\n\n",
                'client' => "👤 <b>КЛИЕНТ:</b>\n",
                'fio' => "ФИО: %s %s\n",
                'phone' => "Телефон: %s\n",
                'email' => "Email: %s\n",
                'delivery' => "🚚 <b>ДОСТАВКА:</b>\n",
                'address' => "Адрес: %s\n",
                'shipping_method' => "Способ: %s\n",
                'payment' => "💳 <b>ОПЛАТА:</b> %s\n\n",
                'products' => "🛍️ <b>ТОВАРЫ:</b>\n",
                'total' => "💰 <b>ИТОГО:</b> %s\n",
                'item' => "%d) <b>%s</b>\n<b>Цена:</b> %s\n<b>Количество:</b> %d\n",
                'attributes' => "<b>Атрибуты:</b>\n",
                'product_link' => "<a href=\"%s\">Ссылка на товар</a>\n",
            ),
            'uk' => array(
                'new_order' => "🆕 <b>НОВЕ ЗАМОВЛЕННЯ</b> <a href=\"%s\">#%d</a>\n\n",
                'order_update' => "🔄 <b>ОНОВЛЕННЯ ЗАМОВЛЕННЯ</b> <a href=\"%s\">#%d</a>\nСтатус змінено: %s → %s\n\n",
                'date' => "📅 <b>Дата:</b> %s\n",
                'status' => "📊 <b>Статус:</b> %s\n\n",
                'client' => "👤 <b>КЛІЄНТ:</b>\n",
                'fio' => "ПІБ: %s %s\n",
                'phone' => "Телефон: %s\n",
                'email' => "Email: %s\n",
                'delivery' => "🚚 <b>ДОСТАВКА:</b>\n",
                'address' => "Адреса: %s\n",
                'shipping_method' => "Спосіб: %s\n",
                'payment' => "💳 <b>ОПЛАТА:</b> %s\n\n",
                'products' => "🛍️ <b>ТОВАРИ:</b>\n",
                'total' => "💰 <b>РАЗОМ:</b> %s\n",
                'item' => "%d) <b>%s</b>\n<b>Ціна:</b> %s\n<b>Кількість:</b> %d\n",
                'attributes' => "<b>Атрибути:</b>\n",
                'product_link' => "<a href=\"%s\">Посилання на товар</a>\n",
            ),
            'en' => array(
                'new_order' => "🆕 <b>NEW ORDER</b> <a href=\"%s\">#%d</a>\n\n",
                'order_update' => "🔄 <b>ORDER UPDATE</b> <a href=\"%s\">#%d</a>\nStatus changed: %s → %s\n\n",
                'date' => "📅 <b>Date:</b> %s\n",
                'status' => "📊 <b>Status:</b> %s\n\n",
                'client' => "👤 <b>CUSTOMER:</b>\n",
                'fio' => "Name: %s %s\n",
                'phone' => "Phone: %s\n",
                'email' => "Email: %s\n",
                'delivery' => "🚚 <b>DELIVERY:</b>\n",
                'address' => "Address: %s\n",
                'shipping_method' => "Method: %s\n",
                'payment' => "💳 <b>PAYMENT:</b> %s\n\n",
                'products' => "🛍️ <b>PRODUCTS:</b>\n",
                'total' => "💰 <b>TOTAL:</b> %s\n",
                'item' => "%d) <b>%s</b>\n<b>Price:</b> %s\n<b>Quantity:</b> %d\n",
                'attributes' => "<b>Attributes:</b>\n",
                'product_link' => "<a href=\"%s\">Product link</a>\n",
            ),
        );
        $t = $texts[$lang];
        $order_id = $order->get_id();
        $order_date = $order->get_date_created()->format('d.m.Y H:i');
        $order_status = strip_tags(wc_get_order_status_name($order->get_status()));

        // Информация о клиенте
        $billing_first_name = $order->get_billing_first_name();
        $billing_last_name = $order->get_billing_last_name();
        $billing_phone = $order->get_billing_phone();
        $billing_email = $order->get_billing_email();

        // Адрес доставки - только shipping, НЕ billing
        $shipping_address = $order->get_formatted_shipping_address();
        // Очистить HTML из адреса
        $shipping_address = strip_tags($shipping_address);

        // Способ доставки из shipping methods
        $shipping_method = '';
        $shipping_methods = $order->get_shipping_methods();
        if (!empty($shipping_methods)) {
            foreach ($shipping_methods as $shipping_item) {
                $shipping_method .= $shipping_item->get_name() . ' ';
            }
        } else {
            // Если нет shipping methods, попробуем получить из line items
            $shipping_items = $order->get_items('shipping');
            foreach ($shipping_items as $shipping_item) {
                $shipping_method .= $shipping_item->get_name() . ' ';
            }
        }

        // Способ оплаты
        $payment_method = $order->get_payment_method_title();

        // Товары в заказе
        $items_text = '';
        $item_number = 1;

        // Принудительно перезагружаем товары из базы данных
        $order_id = $order->get_id();
        global $wpdb;
        $order_items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id = %d AND order_item_type = 'line_item'",
            $order_id
        ));

        if (empty($order_items)) {
            // error_log('WC Telegram: Товары пустые в format_order_message для заказа #' . $order->get_id());
            $items_text = "❌ Товары загружаются...\n";
        } else {
            foreach ($order_items as $order_item_data) {
                // Получаем объект товара через ID
                $item = new WC_Order_Item_Product($order_item_data->order_item_id);

                if (!$item || !$item->get_id()) {
                    continue;
                }

                $product = $item->get_product();
                $quantity = $item->get_quantity();
                $price = $item->get_total();

                $items_text .= sprintf($t['item'], $item_number, $item->get_name(), $this->format_price_for_telegram($price), $quantity);

                // Человекочитаемые вариации товара
                $variation_text = '';

                // Получаем атрибуты из мета-данных
                $item_meta = $item->get_meta_data();
                foreach ($item_meta as $meta) {
                    if (strpos($meta->key, 'pa_') === 0 && !empty($meta->value) && is_string($meta->value)) {
                        $attr_name = $meta->key;
                        $attr_value = $meta->value;
                        $taxonomy = $attr_name;
                        $attr_label = wc_attribute_label($taxonomy);
                        if (empty($attr_label)) {
                            $attr_label = ucfirst(str_replace(['pa_', '_'], ['', ' '], $taxonomy));
                        }
                        if (taxonomy_exists($taxonomy)) {
                            $term = get_term_by('slug', $attr_value, $taxonomy);
                            $value_label = $term ? $term->name : $attr_value;
                        } else {
                            $value_label = $attr_value;
                        }
                        $variation_text .= sprintf("%s: %s\n", $attr_label, $value_label);
                    }
                }

                if (empty($variation_text) && $product && $product->is_type('variation')) {
                    $variation_attributes = $product->get_variation_attributes();
                    foreach ($variation_attributes as $attr_name => $attr_value) {
                        if (empty($attr_value)) continue;
                        $attr_label = wc_attribute_label($attr_name);
                        if (empty($attr_label)) {
                            $attr_label = ucfirst(str_replace(['pa_', '_'], ['', ' '], $attr_name));
                        }
                        if (taxonomy_exists($attr_name)) {
                            $term = get_term_by('slug', $attr_value, $attr_name);
                            $value_label = $term ? $term->name : $attr_value;
                        } else {
                            $value_label = $attr_value;
                        }
                        $variation_text .= sprintf("%s: %s\n", $attr_label, $value_label);
                    }
                }

                if (!empty($variation_text)) {
                    $items_text .= $t['attributes'] . $variation_text;
                }

                if ($product) {
                    $product_url = get_permalink($product->get_id());
                    $items_text .= sprintf($t['product_link'], esc_url($product_url));
                }

                $items_text .= "\n";
                $item_number++;
            }
        }

        // Общая стоимость
        $total = $order->get_total();

        // Получаем источник данных доставки из настроек
        $delivery_data_source = get_option('wc_telegram_delivery_data_source', 'shipping');

        // Формируем данные доставки в зависимости от выбранного источника
        $delivery_info = $this->get_delivery_info($order, $delivery_data_source);

        // Формирование сообщения с кликабельным номером заказа
        $admin_url = admin_url("post.php?post=$order_id&action=edit");


        if ($is_new) {
            $message = sprintf($t['new_order'], esc_url($admin_url), $order_id);
        } else {
            $old_status_name = strip_tags(wc_get_order_status_name($old_status));
            $new_status_name = strip_tags(wc_get_order_status_name($new_status));
            $message = sprintf($t['order_update'], esc_url($admin_url), $order_id, $old_status_name, $new_status_name);
        }

        $message .= sprintf($t['date'], $order_date);
        $message .= sprintf($t['status'], $order_status);

        $message .= $t['client'];
        $message .= sprintf($t['fio'], $billing_first_name, $billing_last_name);
        if ($billing_phone) {
            $message .= sprintf($t['phone'], $billing_phone);
        }
        if ($billing_email) {
            $message .= sprintf($t['email'], $billing_email);
        }
        $message .= "\n";

        // Добавляем информацию о доставке
        if (!empty($delivery_info)) {
            $message .= $delivery_info;
        }

        if ($payment_method) {
            $message .= sprintf($t['payment'], $payment_method);
        }

        $message .= $t['products'] . $items_text;
        $message .= sprintf($t['total'], $this->format_price_for_telegram($total));

        // ПОЛНАЯ ОЧИСТКА ОТ ВСЕХ SPAN ТЕГОВ И ПРОЧЕГО HTML ДЕРЬМА
        $message = $this->sanitize_message_for_telegram($message);

        return $message;
    }

    /**
     * Получить информацию о доставке в зависимости от источника данных
     */
    private function get_delivery_info($order, $source)
    {
        $locale = get_locale();
        switch ($locale) {
            case 'uk':
            case 'uk_UA':
                $lang = 'uk';
                break;
            case 'en':
            case 'en_US':
                $lang = 'en';
                break;
            default:
                $lang = 'ru';
        }

        $texts = array(
            'ru' => array(
                'delivery' => "🚚 <b>ДОСТАВКА:</b>\n",
                'address' => "Адрес: %s\n",
                'shipping_method' => "Способ: %s\n",
                'city' => "Город: %s\n",
                'department' => "Отделение: %s\n",
                'prepayment' => "Предоплата: %s\n",
                'weight' => "Вес: %s\n",
            ),
            'uk' => array(
                'delivery' => "🚚 <b>ДОСТАВКА:</b>\n",
                'address' => "Адреса: %s\n",
                'shipping_method' => "Спосіб: %s\n",
                'city' => "Місто: %s\n",
                'department' => "Відділення: %s\n",
                'prepayment' => "Передоплата: %s\n",
                'weight' => "Вага: %s\n",
            ),
            'en' => array(
                'delivery' => "🚚 <b>DELIVERY:</b>\n",
                'address' => "Address: %s\n",
                'shipping_method' => "Method: %s\n",
                'city' => "City: %s\n",
                'department' => "Department: %s\n",
                'prepayment' => "Prepayment: %s\n",
                'weight' => "Weight: %s\n",
            ),
        );
        $t = $texts[$lang];

        $delivery_text = '';

        switch ($source) {
            case 'billing':
                $delivery_text = $this->get_billing_delivery_info($order, $t);
                break;
            case 'shipping':
                $delivery_text = $this->get_shipping_delivery_info($order, $t);
                break;
            case 'shipping_items':
                $delivery_text = $this->get_shipping_items_delivery_info($order, $t);
                break;
            case 'nova_poshta':
                $delivery_text = $this->get_nova_poshta_delivery_info($order, $t);
                break;
        }

        return $delivery_text;
    }

    /**
     * Получить информацию о доставке из billing данных
     */
    private function get_billing_delivery_info($order, $t)
    {
        $address_lines = array();

        $billing_first_name = $order->get_billing_first_name();
        $billing_last_name = $order->get_billing_last_name();
        $billing_company = $order->get_billing_company();
        $billing_address_1 = $order->get_billing_address_1();
        $billing_address_2 = $order->get_billing_address_2();
        $billing_city = $order->get_billing_city();
        $billing_state = $order->get_billing_state();
        $billing_postcode = $order->get_billing_postcode();
        $billing_country = $order->get_billing_country();

        if ($billing_first_name || $billing_last_name) {
            $address_lines[] = trim($billing_first_name . ' ' . $billing_last_name);
        }
        if ($billing_company) {
            $address_lines[] = $billing_company;
        }
        if ($billing_address_1) {
            $address_lines[] = $billing_address_1;
        }
        if ($billing_address_2) {
            $address_lines[] = $billing_address_2;
        }
        if ($billing_city) {
            $address_lines[] = $billing_city;
        }
        if ($billing_state) {
            $address_lines[] = $billing_state;
        }
        if ($billing_postcode) {
            $address_lines[] = $billing_postcode;
        }
        if ($billing_country) {
            $address_lines[] = $billing_country;
        }

        if (!empty($address_lines)) {
            $delivery_text = $t['delivery'];
            $address_formatted = implode("\n", $address_lines);
            $delivery_text .= sprintf($t['address'], $address_formatted);
            $delivery_text .= "\n";
            return $delivery_text;
        }

        return '';
    }

    /**
     * Получить информацию о доставке из shipping данных
     */
    private function get_shipping_delivery_info($order, $t)
    {
        $address_lines = array();
        $shipping_first_name = $order->get_shipping_first_name();
        $shipping_last_name = $order->get_shipping_last_name();
        $shipping_company = $order->get_shipping_company();
        $shipping_address_1 = $order->get_shipping_address_1();
        $shipping_address_2 = $order->get_shipping_address_2();
        $shipping_city = $order->get_shipping_city();
        $shipping_state = $order->get_shipping_state();
        $shipping_postcode = $order->get_shipping_postcode();
        $shipping_country = $order->get_shipping_country();

        // Получаем способ доставки
        $shipping_method = '';
        $shipping_methods = $order->get_shipping_methods();
        if (!empty($shipping_methods)) {
            foreach ($shipping_methods as $shipping_item) {
                $shipping_method .= $shipping_item->get_name() . ' ';
            }
        }

        $has_shipping_data = !empty($shipping_first_name) || !empty($shipping_last_name) ||
            !empty($shipping_address_1) || !empty($shipping_city) ||
            !empty($shipping_postcode) || !empty($shipping_country);

        if ($has_shipping_data || !empty($shipping_method)) {
            $delivery_text = $t['delivery'];

            if ($has_shipping_data) {
                if ($shipping_first_name || $shipping_last_name) {
                    $address_lines[] = trim($shipping_first_name . ' ' . $shipping_last_name);
                }
                if ($shipping_company) {
                    $address_lines[] = $shipping_company;
                }
                if ($shipping_address_1) {
                    $address_lines[] = $shipping_address_1;
                }
                if ($shipping_address_2) {
                    $address_lines[] = $shipping_address_2;
                }
                if ($shipping_city) {
                    $address_lines[] = $shipping_city;
                }
                if ($shipping_state) {
                    $address_lines[] = $shipping_state;
                }
                if ($shipping_postcode) {
                    $address_lines[] = $shipping_postcode;
                }
                if ($shipping_country) {
                    $address_lines[] = $shipping_country;
                }

                $address_formatted = implode("\n", $address_lines);
                $delivery_text .= sprintf($t['address'], $address_formatted);
            }

            if ($shipping_method) {
                $delivery_text .= sprintf($t['shipping_method'], trim($shipping_method));
            }

            $delivery_text .= "\n";
            return $delivery_text;
        }

        return '';
    }

    /**
     * Получить информацию о доставке из shipping line items
     */
    private function get_shipping_items_delivery_info($order, $t)
    {
        $shipping_items = $order->get_items('shipping');

        if (empty($shipping_items)) {
            return '';
        }

        $delivery_text = $t['delivery'];

        foreach ($shipping_items as $item_id => $shipping_item) {
            $method_name = $shipping_item->get_name();
            $delivery_text .= sprintf($t['shipping_method'], $method_name);

            // Получаем мета-данные shipping item
            $meta_data = $shipping_item->get_meta_data();

            foreach ($meta_data as $meta) {
                $key = $meta->key;
                $value = $meta->value;

                // Обрабатываем специфичные для Новой Почты поля
                switch ($key) {
                    case 'city_id':
                        // Получаем название города по ID если возможно
                        if (function_exists('nova_poshta_get_city_name')) {
                            $city_name = nova_poshta_get_city_name($value);
                            if ($city_name) {
                                $delivery_text .= sprintf($t['city'], $city_name);
                            }
                        }
                        break;
                    case 'warehouse_id':
                        // Получаем название отделения по ID если возможно
                        if (function_exists('nova_poshta_get_warehouse_name')) {
                            $warehouse_name = nova_poshta_get_warehouse_name($value);
                            if ($warehouse_name) {
                                $delivery_text .= sprintf($t['department'], $warehouse_name);
                            }
                        }
                        break;
                    case 'prepayment':
                        $delivery_text .= sprintf($t['prepayment'], $value);
                        break;
                    case 'weight':
                        $delivery_text .= sprintf($t['weight'], $value);
                        break;
                }
            }

            // Если специальные функции недоступны, показываем все мета-данные
            if (!function_exists('nova_poshta_get_city_name')) {
                foreach ($meta_data as $meta) {
                    $key = $meta->key;
                    $value = $meta->value;

                    // Переводим ключи на русский/украинский
                    $translated_keys = array(
                        'city_id' => array('ru' => 'ID города', 'uk' => 'ID міста', 'en' => 'City ID'),
                        'warehouse_id' => array('ru' => 'ID отделения', 'uk' => 'ID відділення', 'en' => 'Warehouse ID'),
                        'prepayment' => array('ru' => 'Предоплата', 'uk' => 'Передоплата', 'en' => 'Prepayment'),
                        'weight' => array('ru' => 'Вес', 'uk' => 'Вага', 'en' => 'Weight'),
                    );

                    $locale = get_locale();
                    $lang = 'en';
                    if (strpos($locale, 'ru') === 0) $lang = 'ru';
                    if (strpos($locale, 'uk') === 0) $lang = 'uk';

                    $display_key = isset($translated_keys[$key]) ? $translated_keys[$key][$lang] : $key;
                    $delivery_text .= sprintf("%s: %s\n", $display_key, $value);
                }
            }
        }

        $delivery_text .= "\n";
        return $delivery_text;
    }

    /**
     * Получить информацию о доставке из Nova Poshta с использованием функций плагина
     */
    private function get_nova_poshta_delivery_info($order, $t)
    {
        $order_id = $order->get_id();

        // Проверяем, доступны ли функции Nova Poshta
        if (!function_exists('nova_poshta_order_get_city_name') || !function_exists('nova_poshta_order_get_warehouse_name')) {
            return $this->get_shipping_items_delivery_info($order, $t); // Fallback
        }

        $shipping_items = $order->get_items('shipping');

        if (empty($shipping_items)) {
            return '';
        }

        $delivery_text = $t['delivery'];

        foreach ($shipping_items as $item_id => $shipping_item) {
            $method_name = $shipping_item->get_name();
            $delivery_text .= sprintf($t['shipping_method'], $method_name);

            // Получаем название города через функцию Nova Poshta
            $city_name = nova_poshta_order_get_city_name($order_id);
            if (!empty($city_name)) {
                $delivery_text .= sprintf($t['city'], $city_name);
            }

            // Получаем название отделения через функцию Nova Poshta
            $warehouse_name = nova_poshta_order_get_warehouse_name($order_id);
            if (!empty($warehouse_name)) {
                $delivery_text .= sprintf($t['department'], $warehouse_name);
            }

            // Получаем адрес курьера если есть
            if (function_exists('nova_poshta_order_get_courier_address')) {
                $courier_address = nova_poshta_order_get_courier_address($order_id);
                if (!empty($courier_address)) {
                    $delivery_text .= sprintf($t['address'], $courier_address);
                }
            }

            // Получаем номер ЭН если есть
            if (function_exists('nova_poshta_order_get_internet_document')) {
                $internet_document = nova_poshta_order_get_internet_document($order_id);
                if (!empty($internet_document)) {
                    // Добавляем поле для номера ЭН в тексты
                    $document_text = '';
                    switch ($t) {
                        case (isset($t['city']) && strpos($t['city'], 'Город') !== false): // русский
                            $document_text = "ЭН: %s\n";
                            break;
                        case (isset($t['city']) && strpos($t['city'], 'Місто') !== false): // украинский
                            $document_text = "ЕН: %s\n";
                            break;
                        default: // английский
                            $document_text = "Tracking: %s\n";
                            break;
                    }
                    $delivery_text .= sprintf($document_text, $internet_document);
                }
            }

            // Получаем остальные мета-данные
            $meta_data = $shipping_item->get_meta_data();
            foreach ($meta_data as $meta) {
                $key = $meta->key;
                $value = $meta->value;

                // Пропускаем уже обработанные поля
                if (in_array($key, ['city_id', 'warehouse_id', 'courier_address', 'internet_document'])) {
                    continue;
                }

                // Обрабатываем остальные поля
                switch ($key) {
                    case 'prepayment':
                        $delivery_text .= sprintf($t['prepayment'], $value);
                        break;
                    case 'weight':
                        $delivery_text .= sprintf($t['weight'], $value);
                        break;
                    default:
                        // Переводим неизвестные ключи
                        $translated_keys = array(
                            'prepayment' => array('ru' => 'Предоплата', 'uk' => 'Передоплата', 'en' => 'Prepayment'),
                            'weight' => array('ru' => 'Вес', 'uk' => 'Вага', 'en' => 'Weight'),
                        );

                        $locale = get_locale();
                        $lang = 'en';
                        if (strpos($locale, 'ru') === 0) $lang = 'ru';
                        if (strpos($locale, 'uk') === 0) $lang = 'uk';

                        $display_key = isset($translated_keys[$key]) ? $translated_keys[$key][$lang] : $key;
                        $delivery_text .= sprintf("%s: %s\n", $display_key, $value);
                        break;
                }
            }
        }

        $delivery_text .= "\n";
        return $delivery_text;
    }

    /**
     * Отправить сообщение в Telegram
     */
    public function send_telegram_message($message)
    {
        $bot_token = get_option('wc_telegram_bot_token');
        $chat_id = get_option('wc_telegram_chat_id');
        $enabled = get_option('wc_telegram_enable_notifications', 'yes');

        // error_log('WC Telegram: send_telegram_message вызван');
        // error_log('WC Telegram: Настройки - enabled: ' . $enabled . ', bot_token: ' . (!empty($bot_token) ? 'установлен' : 'пустой') . ', chat_id: ' . (!empty($chat_id) ? 'установлен' : 'пустой'));

        if ($enabled !== 'yes' || empty($bot_token) || empty($chat_id)) {
            // error_log('WC Telegram: Отправка отменена - неправильные настройки');
            return false;
        }

        $url = "https://api.telegram.org/bot$bot_token/sendMessage";

        $data = array(
            'chat_id' => $chat_id,
            'text' => $message,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true
        );

        // error_log('WC Telegram: Отправляю запрос к API...');

        $response = wp_remote_post($url, array(
            'body' => $data,
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            // error_log('WC Telegram: Ошибка отправки: ' . $response->get_error_message());
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        // error_log('WC Telegram: Ответ API: ' . $body);

        if ($result && $result['ok']) {
            // error_log('WC Telegram: Сообщение отправлено успешно, message_id: ' . $result['result']['message_id']);
            return $result['result']['message_id'];
        }

        // error_log('WC Telegram: Ошибка API: ' . $body);
        return false;
    }

    /**
     * Редактировать сообщение в Telegram
     */
    public function edit_telegram_message($message_id, $new_text)
    {
        $bot_token = get_option('wc_telegram_bot_token');
        $chat_id = get_option('wc_telegram_chat_id');

        if (empty($bot_token) || empty($chat_id)) {
            return false;
        }

        $url = "https://api.telegram.org/bot$bot_token/editMessageText";

        $data = array(
            'chat_id' => $chat_id,
            'message_id' => $message_id,
            'text' => $new_text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true
        );

        $response = wp_remote_post($url, array(
            'body' => $data,
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            // error_log('WC Telegram: Ошибка редактирования: ' . $response->get_error_message());
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if ($result && $result['ok']) {
            return true;
        }

        // error_log('WC Telegram: Ошибка редактирования API: ' . $body);
        return false;
    }

    /**
     * Проверить подключение к Telegram API
     */
    public function test_telegram_connection()
    {
        // Использовать временные настройки для тестирования, если они есть
        $bot_token = get_transient('wc_telegram_temp_token');
        if (!$bot_token) {
            $bot_token = get_option('wc_telegram_bot_token');
        }

        if (empty($bot_token)) {
            return array('success' => false, 'message' => 'Токен бота не указан');
        }

        $url = "https://api.telegram.org/bot$bot_token/getMe";

        $response = wp_remote_get($url, array('timeout' => 15));

        if (is_wp_error($response)) {
            return array('success' => false, 'message' => 'Ошибка соединения: ' . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if ($result && $result['ok']) {
            $bot_info = $result['result'];
            return array(
                'success' => true,
                'message' => sprintf('Подключение успешно! Бот: @%s (%s)', $bot_info['username'], $bot_info['first_name'])
            );
        }

        return array('success' => false, 'message' => 'Неверный токен бота');
    }

    /**
     * Отправить тестовое сообщение
     */
    public function send_test_message()
    {
        // Использовать временные настройки
        $bot_token = get_transient('wc_telegram_temp_token');
        $chat_id = get_transient('wc_telegram_temp_chat_id');

        if (!$bot_token) {
            $bot_token = get_option('wc_telegram_bot_token');
        }
        if (!$chat_id) {
            $chat_id = get_option('wc_telegram_chat_id');
        }

        if (empty($bot_token) || empty($chat_id)) {
            return array('success' => false, 'message' => 'Токен бота или Chat ID не указаны');
        }

        $test_message = "🧪 <b>ТЕСТОВОЕ СООБЩЕНИЕ</b>\n\n";
        $test_message .= "✅ Подключение к Telegram API работает корректно!\n";
        $test_message .= "📅 Время отправки: " . date('d.m.Y H:i:s') . "\n";
        $test_message .= "🌐 Сайт: " . get_site_url() . "\n\n";
        $test_message .= "Плагин WooCommerce Telegram Notifications готов к работе! 🚀";

        $url = "https://api.telegram.org/bot$bot_token/sendMessage";

        $data = array(
            'chat_id' => $chat_id,
            'text' => $test_message,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true
        );

        $response = wp_remote_post($url, array(
            'body' => $data,
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            return array('success' => false, 'message' => 'Ошибка отправки: ' . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);

        if ($result && $result['ok']) {
            return array('success' => true, 'message' => 'Тестовое сообщение отправлено успешно!');
        }

        $error_description = isset($result['description']) ? $result['description'] : 'Неизвестная ошибка API';
        return array('success' => false, 'message' => 'Ошибка API: ' . $error_description);
    }
}

// Инициализировать плагин
function wc_telegram_notifications_init()
{
    return WC_Telegram_Notifications::get_instance();
}

// Хук для инициализации плагина после загрузки всех плагинов
add_action('plugins_loaded', 'wc_telegram_notifications_init');

// AJAX обработчик для тестирования подключения
add_action('wp_ajax_test_telegram_connection', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав');
    }

    check_ajax_referer('wc_telegram_test', 'nonce');

    // Получить параметры из запроса для тестирования
    $token = sanitize_text_field($_POST['token']);
    $chat_id = sanitize_text_field($_POST['chat_id']);

    if (empty($token)) {
        wp_send_json(array('success' => false, 'message' => 'Токен бота не указан'));
        return;
    }

    // Тест подключения к API
    $url = "https://api.telegram.org/bot$token/getMe";
    $response = wp_remote_get($url, array('timeout' => 15));

    if (is_wp_error($response)) {
        wp_send_json(array('success' => false, 'message' => 'Ошибка соединения: ' . $response->get_error_message()));
        return;
    }

    $body = wp_remote_retrieve_body($response);
    $result = json_decode($body, true);

    if ($result && $result['ok']) {
        $bot_info = $result['result'];
        $message = sprintf('Подключение успешно! Бот: @%s (%s)', $bot_info['username'], $bot_info['first_name']);

        // Если указан Chat ID, попробовать отправить тестовое сообщение
        if (!empty($chat_id)) {
            $test_message = "🧪 Тестовое сообщение от WooCommerce Telegram Notifications\n\n✅ Подключение работает корректно!";

            $send_url = "https://api.telegram.org/bot$token/sendMessage";
            $send_data = array(
                'chat_id' => $chat_id,
                'text' => $test_message,
                'parse_mode' => 'HTML'
            );

            $send_response = wp_remote_post($send_url, array(
                'body' => $send_data,
                'timeout' => 30
            ));

            if (!is_wp_error($send_response)) {
                $send_body = wp_remote_retrieve_body($send_response);
                $send_result = json_decode($send_body, true);

                if ($send_result && $send_result['ok']) {
                    $message .= '\n\n✅ Тестовое сообщение отправлено успешно!';
                } else {
                    $error_desc = isset($send_result['description']) ? $send_result['description'] : 'Неизвестная ошибка';
                    $message .= '\n\n❌ Ошибка отправки тестового сообщения: ' . $error_desc;
                }
            }
        }

        wp_send_json(array('success' => true, 'message' => $message));
    } else {
        wp_send_json(array('success' => false, 'message' => 'Неверный токен бота'));
    }
});

// AJAX обработчик для временного сохранения настроек
add_action('wp_ajax_save_telegram_settings_temp', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав');
    }

    check_ajax_referer('wc_telegram_temp', 'nonce');

    $token = sanitize_text_field($_POST['token']);
    $chat_id = sanitize_text_field($_POST['chat_id']);

    // Временно сохранить в транзиентах для тестирования
    set_transient('wc_telegram_temp_token', $token, 300); // 5 минут
    set_transient('wc_telegram_temp_chat_id', $chat_id, 300);

    wp_send_json_success('Настройки временно сохранены');
});

// AJAX обработчик для отправки тестового сообщения
add_action('wp_ajax_send_telegram_test_message', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_die('Недостаточно прав');
    }

    check_ajax_referer('wc_telegram_test', 'nonce');

    $plugin = WC_Telegram_Notifications::get_instance();
    $result = $plugin->send_test_message();

    wp_send_json($result);
});
