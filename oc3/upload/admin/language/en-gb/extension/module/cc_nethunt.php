<?php
$_['heading_title']   = 'NetHunt Sync';

$_['text_extension']  = 'Extensions';
$_['text_home']       = 'Home';
$_['text_success']    = 'Settings saved!';
$_['text_edit']       = 'NetHunt sync settings';
$_['text_general']    = 'General';
$_['text_connection'] = 'Connection';
$_['text_on_create']  = 'On order placement';
$_['text_on_status']  = 'On status change';
$_['text_log_link']   = 'Sync journal';
$_['text_test_ok']    = 'Connection OK';
$_['text_secret_set'] = '(saved — leave blank to keep unchanged)';
$_['text_routing']    = 'NetHunt folder';
$_['text_log']        = 'Sync journal (last 100)';
$_['text_empty']      = 'No records.';

$_['entry_status']         = 'Module status';
$_['entry_api_key']        = 'API token (Bearer)';
$_['entry_send_on']        = 'When to send';
$_['entry_trigger']        = 'Trigger status';
$_['entry_skip_zero']      = 'Skip zero-price line items';
$_['entry_include_ship']   = 'Include shipping cost';
$_['entry_retry']          = 'Retry failed pushes (cron)';
$_['entry_max_attempts']   = 'Max attempts';
$_['entry_source']         = 'Source label';
$_['entry_folder_id']      = 'Orders folder id';

$_['column_order']    = 'Order';
$_['column_status']   = 'Status';
$_['column_external'] = 'NetHunt ID';
$_['column_attempts'] = 'Attempts';
$_['column_error']    = 'Error';
$_['column_updated']  = 'Updated';

$_['button_save'] = 'Save';
$_['button_test'] = 'Test connection';

$_['help_api_key'] = 'NetHunt account → Settings → API & MCP → Create token. Sent as Authorization: Bearer, stored encrypted; leave blank to keep the existing token.';
$_['help_send_on'] = 'Placement sends right after checkout; status change sends when the order reaches the selected status.';
$_['help_routing'] = 'Leave blank — the module creates an "OpenCart Orders" folder with all required fields on save. Set an existing folder id and the module adds only the missing fields (Phone, Email, Total, Products...).';
$_['error_folder']  = 'Settings saved, but the NetHunt folder could not be connected:';

$_['error_permission'] = 'You do not have permission to manage this module!';

// OpenCart 3 additions
$_['text_enabled']  = 'Enabled';
$_['text_disabled'] = 'Disabled';
$_['entry_cron']    = 'Cron: retry failed pushes';
$_['help_cron']     = 'OpenCart 3 has no task scheduler — add this URL to your hosting crontab (hourly is fine).';

$_['entry_cron_token'] = 'Cron token (optional)';
$_['help_cron_token']  = 'If set, the retry URL requires &token=&lt;value&gt;: index.php?route=extension/module/cc_nethunt/cronRetry&amp;token=&lt;value&gt;. Leave empty to keep the endpoint open.';
