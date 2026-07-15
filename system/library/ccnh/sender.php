<?php
namespace Opencart\System\Library\Ccnh;

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/client.php';

/**
 * Pushes a mapped order to NetHunt idempotently and records the attempt in
 * the sync journal. A completed journal row short-circuits, so re-firing the
 * order event never creates a duplicate NetHunt record.
 *
 * The OrderMapper output is keyed by canonical field NAMES; this class
 * translates them to the folder-specific field ids through the field map
 * stored by the admin controller (JSON in settings). The record title travels
 * under the literal id "name"; names missing from the map are skipped.
 */
class Sender {
	private $db;
	private Settings $settings;
	private Logger $logger;

	public function __construct($db, Settings $settings) {
		$this->db       = $db;
		$this->settings = $settings;
		$this->logger   = new Logger($db);
	}

	/**
	 * @param array $named OrderMapper::build output (canonical name => value).
	 * @return array{ok:bool,external_id?:string,error?:string,skipped?:bool}
	 */
	public function send(int $orderId, array $named): array {
		if ($this->logger->isCompleted($orderId)) {
			return ['ok' => true, 'skipped' => true];
		}

		$folderId = (string)$this->settings->get('folder_id', '');
		$fields   = $this->mapFields($named);

		$id     = $this->logger->begin($orderId);
		$client = new Client((string)$this->settings->get('api_key', ''));

		try {
			$res = $client->createRecord($folderId, $fields);
		} catch (\Throwable $e) {
			$this->logger->fail($id, $e->getMessage(), '', '');
			return ['ok' => false, 'error' => $e->getMessage()];
		}

		$reqJson = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		// NetHunt returns 200 with {"id":"...","folderId":"...","fields":{...}}.
		$recordId = '';
		if (!empty($res['ok']) && is_array($res['json'])) {
			$recordId = (string)($res['json']['id'] ?? '');
		}

		if (!empty($res['ok']) && $recordId !== '') {
			$this->logger->complete($id, $recordId, (string)$reqJson, (string)$res['body']);
			return ['ok' => true, 'external_id' => $recordId];
		}

		$err = $res['error'] !== '' ? $res['error'] : 'No record id in response';
		$this->logger->fail($id, $err, (string)$reqJson, (string)$res['body']);
		return ['ok' => false, 'error' => $err];
	}

	/**
	 * Translate canonical field names into folder field ids via the stored map.
	 *
	 * @param array $named Canonical field name => value.
	 * @return array Field id => value.
	 */
	private function mapFields(array $named): array {
		$map = json_decode((string)$this->settings->get('field_map', ''), true);
		$map = is_array($map) ? $map : [];

		$fields = [];
		foreach ($named as $name => $value) {
			if ($name === 'name') {
				$fields['name'] = $value;
				continue;
			}
			if (isset($map[$name]) && (string)$map[$name] !== '') {
				$fields[(string)$map[$name]] = $value;
			}
		}
		return $fields;
	}
}
