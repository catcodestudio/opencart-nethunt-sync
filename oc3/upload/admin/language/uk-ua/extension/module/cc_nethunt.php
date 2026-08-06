<?php
$_['heading_title']   = 'NetHunt Sync';

$_['text_extension']  = 'Розширення';
$_['text_home']       = 'Головна';
$_['text_success']    = 'Налаштування збережено!';
$_['text_edit']       = 'Налаштування синхронізації з NetHunt';
$_['text_general']    = 'Загальні';
$_['text_connection'] = 'Підключення';
$_['text_on_create']  = 'При створенні замовлення';
$_['text_on_status']  = 'При зміні статусу';
$_['text_log_link']   = 'Журнал синхронізації';
$_['text_test_ok']    = 'Зʼєднання OK';
$_['text_secret_set'] = '(збережено — залиште порожнім, щоб не змінювати)';
$_['text_routing']    = 'Папка NetHunt';
$_['text_log']        = 'Журнал синхронізації (останні 100)';
$_['text_empty']      = 'Записів немає.';

$_['entry_status']         = 'Статус модуля';
$_['entry_api_key']        = 'API-токен (Bearer)';
$_['entry_send_on']        = 'Коли надсилати';
$_['entry_trigger']        = 'Статус-тригер';
$_['entry_skip_zero']      = 'Пропускати позиції з нульовою ціною';
$_['entry_include_ship']   = 'Додавати вартість доставки';
$_['entry_retry']          = 'Повторні спроби (cron)';
$_['entry_max_attempts']   = 'Макс. спроб';
$_['entry_source']         = 'Мітка джерела';
$_['entry_folder_id']      = 'ID папки для замовлень';

$_['column_order']    = 'Замовлення';
$_['column_status']   = 'Статус';
$_['column_external'] = 'ID у NetHunt';
$_['column_attempts'] = 'Спроб';
$_['column_error']    = 'Помилка';
$_['column_updated']  = 'Оновлено';

$_['button_save'] = 'Зберегти';
$_['button_test'] = 'Перевірити зʼєднання';

$_['help_api_key'] = 'Кабінет NetHunt → Settings → API & MCP → Create token. Токен передається у заголовку Authorization: Bearer, зберігається у зашифрованому вигляді; порожнє поле = не змінювати наявний токен.';
$_['help_send_on'] = 'Створення надсилає одразу після оформлення; зміна статусу — коли замовлення отримає обраний статус.';
$_['help_routing'] = 'Залиште порожнім — модуль сам створить папку «OpenCart Orders» з усіма потрібними полями при збереженні. Якщо вказати ID існуючої папки, модуль додасть лише відсутні поля (Phone, Email, Total, Products...).';
$_['error_folder']  = 'Налаштування збережено, але папку NetHunt не підключено:';

$_['error_permission'] = 'У вас немає прав керувати цим модулем!';

// OpenCart 3 additions
$_['text_enabled']  = 'Увімкнено';
$_['text_disabled'] = 'Вимкнено';
$_['entry_cron']    = 'Cron: повторні спроби';
$_['help_cron']     = 'В OpenCart 3 немає планувальника — додайте цей URL у crontab хостингу (наприклад щогодини).';

$_['entry_cron_token'] = 'Cron-токен (необовʼязково)';
$_['help_cron_token']  = 'Якщо задано, URL повторних спроб вимагає &token=&lt;значення&gt;: index.php?route=extension/module/cc_nethunt/cronRetry&amp;token=&lt;значення&gt;. Порожнє поле лишає ендпоінт відкритим.';
