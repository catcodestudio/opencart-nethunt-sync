<?php
namespace Opencart\System\Library\Ccnh;

require_once __DIR__ . '/http.php';

/**
 * NetHunt CRM API client.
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
 *
 * Docs: https://nethunt.com/api/docs
 */
class Client {
	private const BASE = 'https://nethunt.com/api/v2';

	private string $token;

	public function __construct(string $token) {
		$this->token = trim($token);
	}

	/**
	 * Create a record (order) inside a NetHunt folder.
	 *
	 * @param array $fields Field values keyed by field id ("name" for the Name field).
	 * @return array{ok:bool,status:int,body:string,json:?array,error:string}
	 */
	public function createRecord(string $folderId, array $fields): array {
		return $this->request('POST', '/folders/' . rawurlencode($folderId) . '/records', ['fields' => $fields]);
	}

	/**
	 * Partially update an existing record (omitted field ids stay untouched).
	 *
	 * @return array{ok:bool,status:int,body:string,json:?array,error:string}
	 */
	public function updateRecord(string $folderId, string $recordId, array $fields): array {
		return $this->request('PATCH', '/folders/' . rawurlencode($folderId) . '/records/' . rawurlencode($recordId), ['fields' => $fields]);
	}

	/** List folders accessible to the token (no fields[] in list responses). */
	public function listFolders(): array {
		return $this->request('GET', '/folders', null);
	}

	/** Fetch a single folder including its full field schema. */
	public function getFolder(string $folderId): array {
		return $this->request('GET', '/folders/' . rawurlencode($folderId), null);
	}

	/** Create a folder, optionally with an initial set of fields. */
	public function createFolder(string $name, array $fields = []): array {
		$body = ['name' => $name];
		if ($fields) {
			$body['fields'] = $fields;
		}
		return $this->request('POST', '/folders', $body);
	}

	/** Add a single field to an existing folder. */
	public function addField(string $folderId, array $field): array {
		return $this->request('POST', '/folders/' . rawurlencode($folderId) . '/fields', $field);
	}

	/** Cheap authenticated read used by the "test connection" button. */
	public function testConnection(): array {
		return $this->listFolders();
	}

	private function request(string $method, string $path, ?array $body = null): array {
		if ($this->token === '') {
			return ['ok' => false, 'status' => 0, 'body' => '', 'json' => null, 'error' => 'NetHunt API token is empty'];
		}

		$res     = Http::json($method, self::BASE . $path, ['Authorization' => 'Bearer ' . $this->token], $body, 25);
		$decoded = json_decode($res['body'], true);
		$json    = is_array($decoded) ? $decoded : null;

		// 2xx = success. Errors: { error: CODE, message, traceId } (400 INVALID_REQUEST,
		// 401 UNAUTHORIZED, 404 FOLDER_NOT_FOUND, 429 RATE_LIMIT_EXCEEDED...).
		$ok = $res['status'] >= 200 && $res['status'] < 300;

		$error = '';
		if (!$ok) {
			$error = self::extractError($json, $res['status'], $res['error'] ?? '');
		}

		return [
			'ok'     => $ok,
			'status' => $res['status'],
			'body'   => $res['body'],
			'json'   => $json,
			'error'  => $error,
		];
	}

	private static function extractError(?array $json, int $status, string $transport): string {
		if (is_array($json)) {
			$code = !empty($json['error']) && is_scalar($json['error']) ? (string)$json['error'] : '';
			$msg  = !empty($json['message']) && is_scalar($json['message']) ? (string)$json['message'] : '';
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
