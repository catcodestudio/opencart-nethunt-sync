<?php
require_once DIR_SYSTEM . 'library/ccnh/client.php';

/**
 * Ensures the NetHunt folder used for orders exists and has every field the
 * module sends (OpenCart 3.x). NetHunt records are typed per-folder: record
 * payload keys are folder-specific field ids, so provisioning returns a
 * name => id map that the admin controller persists into the module settings
 * (JSON) for the Sender.
 *
 * Two modes, both idempotent:
 *  - empty folder id -> POST /folders creates "OpenCart Orders (label)" with
 *    the full canonical field set in one call;
 *  - folder id given -> GET /folders/{id}, add missing canonical fields one by
 *    one (existing fields are matched by name, case-insensitive).
 */
class CcNhFolderProvisioner {

	/** Canonical order fields; the built-in Name field (id "name") is not listed. */
	public static function fieldDefinitions() {
		return array(
			'Phone'           => array('type' => 'phoneNumber'),
			'Email'           => array('type' => 'email'),
			'Total'           => array('type' => 'number'),
			'Currency'        => array('type' => 'singleLineText'),
			'Products'        => array('type' => 'multiLineText'),
			'Payment method'  => array('type' => 'singleLineText'),
			'Shipping method' => array('type' => 'singleLineText'),
			'Address'         => array('type' => 'singleLineText'),
			'Comment'         => array('type' => 'multiLineText'),
			'Order link'      => array('type' => 'website'),
			'Order status'    => array('type' => 'singleLineText'),
		);
	}

	/** Lowercase helper that survives hosts without mbstring. */
	private static function lower($s) {
		return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
	}

	public static function ensure($token, $folderId, $label) {
		$client = new CcNhClient($token);

		if ($folderId === '') {
			$fields = array();
			foreach (self::fieldDefinitions() as $name => $def) {
				$fields[] = array_merge(array('name' => $name), $def);
			}
			$res = $client->createFolder('OpenCart Orders (' . $label . ')', $fields);
			if (empty($res['ok']) || empty($res['json']['id'])) {
				return array('ok' => false, 'folder_id' => '', 'field_map' => array(), 'message' => $res['error'] !== '' ? $res['error'] : 'Failed to create NetHunt folder');
			}
			$folder = $res['json'];
		} else {
			$res = $client->getFolder($folderId);
			if (empty($res['ok']) || empty($res['json']['id'])) {
				return array('ok' => false, 'folder_id' => $folderId, 'field_map' => array(), 'message' => $res['error'] !== '' ? $res['error'] : 'NetHunt folder not found');
			}
			$folder = $res['json'];

			// Create the canonical fields the folder is still missing.
			$existing = array();
			foreach ((array)(isset($folder['fields']) ? $folder['fields'] : array()) as $f) {
				if (isset($f['name'], $f['id'])) {
					$existing[self::lower((string)$f['name'])] = (string)$f['id'];
				}
			}
			foreach (self::fieldDefinitions() as $name => $def) {
				if (isset($existing[self::lower($name)])) {
					continue;
				}
				$add = $client->addField((string)$folder['id'], array_merge(array('name' => $name), $def));
				if (!empty($add['ok']) && !empty($add['json']['id'])) {
					$folder['fields'][] = $add['json'];
				}
				// A failed optional field is not fatal — the Sender simply skips
				// canonical fields with no id in the map.
			}
		}

		$map = array();
		foreach ((array)(isset($folder['fields']) ? $folder['fields'] : array()) as $f) {
			if (isset($f['name'], $f['id'])) {
				$map[(string)$f['name']] = (string)$f['id'];
			}
		}

		return array(
			'ok'        => true,
			'folder_id' => (string)$folder['id'],
			'field_map' => $map,
			'message'   => 'Folder "' . (string)(isset($folder['name']) ? $folder['name'] : $folder['id']) . '" connected (' . count($map) . ' fields)',
		);
	}
}
