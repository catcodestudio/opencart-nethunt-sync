<?php
namespace Opencart\System\Library\Ccnh;

require_once __DIR__ . '/client.php';

/**
 * Ensures the NetHunt folder used for orders exists and has every field the
 * module sends. NetHunt records are typed per-folder: record payload keys are
 * folder-specific field ids, so provisioning returns a name => id map that the
 * admin controller persists into the module settings (JSON) for the Sender.
 *
 * Two modes, both idempotent:
 *  - empty folder id -> POST /folders creates "OpenCart Orders (label)" with
 *    the full canonical field set in one call;
 *  - folder id given -> GET /folders/{id}, add missing canonical fields one by
 *    one (existing fields are matched by name, case-insensitive).
 */
class FolderProvisioner {

	/** Canonical order fields; the built-in Name field (id "name") is not listed. */
	public static function fieldDefinitions(): array {
		return [
			'Phone'           => ['type' => 'phoneNumber'],
			'Email'           => ['type' => 'email'],
			'Total'           => ['type' => 'number'],
			'Currency'        => ['type' => 'singleLineText'],
			'Products'        => ['type' => 'multiLineText'],
			'Payment method'  => ['type' => 'singleLineText'],
			'Shipping method' => ['type' => 'singleLineText'],
			'Address'         => ['type' => 'singleLineText'],
			'Comment'         => ['type' => 'multiLineText'],
			'Order link'      => ['type' => 'website'],
			'Order status'    => ['type' => 'singleLineText'],
		];
	}

	/**
	 * @param string $token    NetHunt API token.
	 * @param string $folderId Folder id ('' = create a new one).
	 * @param string $label    Store label used in the auto-created folder name.
	 * @return array{ok:bool,folder_id:string,field_map:array,message:string}
	 */
	public static function ensure(string $token, string $folderId, string $label): array {
		$client = new Client($token);

		if ($folderId === '') {
			$fields = [];
			foreach (self::fieldDefinitions() as $name => $def) {
				$fields[] = array_merge(['name' => $name], $def);
			}
			$res = $client->createFolder('OpenCart Orders (' . $label . ')', $fields);
			if (empty($res['ok']) || empty($res['json']['id'])) {
				return ['ok' => false, 'folder_id' => '', 'field_map' => [], 'message' => $res['error'] !== '' ? $res['error'] : 'Failed to create NetHunt folder'];
			}
			$folder = $res['json'];
		} else {
			$res = $client->getFolder($folderId);
			if (empty($res['ok']) || empty($res['json']['id'])) {
				return ['ok' => false, 'folder_id' => $folderId, 'field_map' => [], 'message' => $res['error'] !== '' ? $res['error'] : 'NetHunt folder not found'];
			}
			$folder = $res['json'];

			// Create the canonical fields the folder is still missing.
			$existing = [];
			foreach ((array)($folder['fields'] ?? []) as $f) {
				if (isset($f['name'], $f['id'])) {
					$existing[mb_strtolower((string)$f['name'])] = (string)$f['id'];
				}
			}
			foreach (self::fieldDefinitions() as $name => $def) {
				if (isset($existing[mb_strtolower($name)])) {
					continue;
				}
				$add = $client->addField((string)$folder['id'], array_merge(['name' => $name], $def));
				if (!empty($add['ok']) && !empty($add['json']['id'])) {
					$folder['fields'][] = $add['json'];
				}
				// A failed optional field is not fatal — the Sender simply skips
				// canonical fields with no id in the map.
			}
		}

		$map = [];
		foreach ((array)($folder['fields'] ?? []) as $f) {
			if (isset($f['name'], $f['id'])) {
				$map[(string)$f['name']] = (string)$f['id'];
			}
		}

		return [
			'ok'        => true,
			'folder_id' => (string)$folder['id'],
			'field_map' => $map,
			'message'   => 'Folder "' . (string)($folder['name'] ?? $folder['id']) . '" connected (' . count($map) . ' fields)',
		];
	}
}
