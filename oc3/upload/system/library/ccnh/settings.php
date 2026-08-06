<?php
require_once DIR_SYSTEM . 'library/ccnh/crypto.php';

/**
 * Settings repository over the OpenCart config (OpenCart 3.x). Values live under
 * module_cc_nethunt_*; the secret api_key is transparently decrypted.
 */
class CcNhSettings {
	public static $secret_keys = array('api_key');

	private $config;
	private $cache = null;

	public function __construct($config) {
		$this->config = $config;
	}

	public static function defaults() {
		return array(
			'status'         => '0',
			'api_key'        => '',
			'folder_id'      => '',
			'field_map'      => '',          // JSON: canonical field name => NetHunt field id
			'send_on'        => 'create',    // create | status
			'trigger_status' => '1',         // OC order_status_id when send_on = status
			'skip_zero'      => '1',
			'include_ship'   => '1',
			'retry_enabled'  => '1',
			'max_attempts'   => '5',
			'source_label'   => 'OpenCart',
			'cron_token'     => '',         // optional shared secret for the public cron URL
		);
	}

	public function all() {
		if ($this->cache !== null) {
			return $this->cache;
		}
		$out = self::defaults();
		foreach ($out as $key => $default) {
			$val = $this->config->get('module_cc_nethunt_' . $key);
			if ($val !== null && $val !== '') {
				$out[$key] = $val;
			}
		}
		foreach (self::$secret_keys as $secret) {
			if (!empty($out[$secret])) {
				$out[$secret] = CcNhCrypto::decrypt((string)$out[$secret]);
			}
		}
		$this->cache = $out;
		return $out;
	}

	public function get($key, $default = null) {
		$all = $this->all();
		return isset($all[$key]) ? $all[$key] : $default;
	}

	public function isConfigured() {
		return (string)$this->get('api_key', '') !== '' && (string)$this->get('folder_id', '') !== '';
	}
}
