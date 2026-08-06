<?php
require_once DIR_SYSTEM . 'library/ccnh/http.php';

/**
 * NetHunt CRM API client (OpenCart 3.x — no namespaces).
 *
 * Public REST API v2 — one host, Bearer token (no per-account domain):
 *   Base: https://nethunt.com/api/v2   Auth: header  Authorization: Bearer <token>
 *
 * Records live inside folders; field keys in a record payload are the
 * folder-specific field ids (the Name field id is the literal string "name"):
 *   GET  /folders                    -> 200 [ {id,name,...} ]        (no fields[])
 *   GET  /folders/{id}               -> 200 { ..., fields:[{id,name,type}] }
 *   POST /folders                    -> 200 { id, fields:[...] }
 *   POST /folders/{id}/fields        -> 200 { id, name, ... }
 *   POST /folders/{id}/records       -> 200 { id, folderId, fields:{...} }
 *   PATCH /folders/{id}/records/{r}  -> 200
 */
class CcNhClient {
	const BASE = 'https://nethunt.com/api/v2';

	private $token;

	public function __construct($token) {
		$this->token = trim((string)$token);
	}

	public function createRecord($folderId, $fields) {
		return $this->request('POST', '/folders/' . rawurlencode($folderId) . '/records', array('fields' => $fields));
	}

	public function updateRecord($folderId, $recordId, $fields) {
		return $this->request('PATCH', '/folders/' . rawurlencode($folderId) . '/records/' . rawurlencode($recordId), array('fields' => $fields));
	}

	/** List folders accessible to the token (no fields[] in list responses). */
	public function listFolders() {
		return $this->request('GET', '/folders', null);
	}

	/** Fetch a single folder including its full field schema. */
	public function getFolder($folderId) {
		return $this->request('GET', '/folders/' . rawurlencode($folderId), null);
	}

	public function createFolder($name, $fields = array()) {
		$body = array('name' => $name);
		if ($fields) {
			$body['fields'] = $fields;
		}
		return $this->request('POST', '/folders', $body);
	}

	public function addField($folderId, $field) {
		return $this->request('POST', '/folders/' . rawurlencode($folderId) . '/fields', $field);
	}

	/** Cheap authenticated read used by the "test connection" button. */
	public function testConnection() {
		return $this->listFolders();
	}

	private function request($method, $path, $body = null) {
		if ($this->token === '') {
			return array('ok' => false, 'status' => 0, 'body' => '', 'json' => null, 'error' => 'NetHunt API token is empty');
		}

		$res     = CcNhHttp::json($method, self::BASE . $path, array('Authorization' => 'Bearer ' . $this->token), $body, 25);
		$decoded = json_decode($res['body'], true);
		$json    = is_array($decoded) ? $decoded : null;

		// 2xx = success. Errors: { error: CODE, message, traceId } (400 INVALID_REQUEST,
		// 401 UNAUTHORIZED, 404 FOLDER_NOT_FOUND, 429 RATE_LIMIT_EXCEEDED...).
		$ok = $res['status'] >= 200 && $res['status'] < 300;

		$error = '';
		if (!$ok) {
			$error = self::extractError($json, (int)$res['status'], isset($res['error']) ? $res['error'] : '');
		}

		return array(
			'ok'     => $ok,
			'status' => (int)$res['status'],
			'body'   => $res['body'],
			'json'   => $json,
			'error'  => $error,
		);
	}

	private static function extractError($json, $status, $transport) {
		if (is_array($json)) {
			$code = (!empty($json['error']) && is_scalar($json['error'])) ? (string)$json['error'] : '';
			$msg  = (!empty($json['message']) && is_scalar($json['message'])) ? (string)$json['message'] : '';
			if ($code !== '' || $msg !== '') {
				return trim($code . ($code !== '' && $msg !== '' ? ': ' : '') . $msg);
			}
		}
		if ($status === 401) {
			return 'Invalid API token (HTTP 401)';
		}
		return 'HTTP ' . $status . ($transport ? ' ' . $transport : '');
	}
}
