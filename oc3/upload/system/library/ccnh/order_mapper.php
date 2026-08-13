<?php
require_once DIR_SYSTEM . 'library/ccnh/settings.php';

/**
 * Turns an OpenCart 3 order (model_checkout_order->getOrder plus order_product /
 * order_total rows) into NetHunt record values keyed by the canonical field
 * NAMES provisioned by CcNhFolderProvisioner (Phone, Email, Total, Products, ...)
 * plus the built-in "name" key for the record title. The Sender translates
 * names to folder-specific field ids through the stored field map.
 *
 * OpenCart 3 differs from 4: payment_method / shipping_method are flat strings
 * on the order row, not arrays.
 *
 * 🔴 Currency. OpenCart stores order.total, order_product.price/total and
 * order_total.value in the shop's BASE currency, while order.currency_value is
 * the rate to the currency the customer was actually charged in
 * (order.currency_code). Sending the raw database numbers next to that currency
 * code means a shop whose base currency is not its selling currency reports the
 * wrong money: on a USD-based shop selling in UAH a 7 470 ₴ order arrives as
 * "180 UAH". Every amount below is therefore multiplied by the order's own
 * historical rate.
 */
class CcNhOrderMapper {
	public static function build($db, $order, $settings) {
		$orderId  = (int)$order['order_id'];
		$skipZero = $settings->get('skip_zero', '1') === '1';
		$inclShip = $settings->get('include_ship', '1') === '1';
		$currency = (string)(isset($order['currency_code']) ? $order['currency_code'] : 'UAH');

		// A missing/zero rate would silently zero every amount — treat it as 1.
		$rate = isset($order['currency_value']) ? (float)$order['currency_value'] : 1.0;
		if ($rate <= 0) {
			$rate = 1.0;
		}

		$rows = $db->query("SELECT op.product_id, op.name, op.model, op.quantity, op.price, op.total,
				COALESCE(p.sku, '') AS sku
			FROM `" . DB_PREFIX . "order_product` op
			LEFT JOIN `" . DB_PREFIX . "product` p ON p.product_id = op.product_id
			WHERE op.order_id = " . $orderId)->rows;

		// Line items become a readable multi-line list: "2 × Product (SKU) — 300 UAH".
		$lines = array();
		foreach ($rows as $r) {
			$qty   = (float)$r['quantity'];
			$price = round((float)$r['price'] * $rate, 2);
			if ($qty <= 0) {
				continue;
			}
			if ($skipZero && $price * $qty <= 0.0001) {
				continue;
			}
			$name = (string)$r['name'];
			$sku  = (string)($r['sku'] !== '' ? $r['sku'] : $r['model']);

			$lines[] = sprintf(
				'%s × %s%s — %s %s',
				rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'),
				$name,
				$sku !== '' ? ' (' . $sku . ')' : '',
				number_format($price * $qty, 2, '.', ''),
				$currency
			);
		}

		$shipName = (string)(isset($order['shipping_method']) ? $order['shipping_method'] : '');

		// Shipping cost becomes its own list line so the total reconciles.
		if ($inclShip) {
			$ship     = $db->query("SELECT value FROM `" . DB_PREFIX . "order_total` WHERE order_id = " . $orderId . " AND code = 'shipping' LIMIT 1")->row;
			$shipCost = round((float)(isset($ship['value']) ? $ship['value'] : 0) * $rate, 2);
			if ($shipCost > 0) {
				$lines[] = sprintf('%s — %s %s', $shipName !== '' ? $shipName : 'Доставка', number_format($shipCost, 2, '.', ''), $currency);
			}
		}

		$paymentName = (string)(isset($order['payment_method']) ? $order['payment_method'] : '');

		$shipCity    = (string)(isset($order['shipping_city']) && $order['shipping_city'] !== '' ? $order['shipping_city'] : (isset($order['payment_city']) ? $order['payment_city'] : ''));
		$shipAddress = trim(implode(', ', array_filter(array(
			(string)(isset($order['shipping_address_1']) ? $order['shipping_address_1'] : ''),
			(string)(isset($order['shipping_address_2']) ? $order['shipping_address_2'] : ''),
		))));
		if ($shipAddress === '') {
			$shipAddress = trim(implode(', ', array_filter(array(
				(string)(isset($order['payment_address_1']) ? $order['payment_address_1'] : ''),
				(string)(isset($order['payment_address_2']) ? $order['payment_address_2'] : ''),
			))));
		}
		$address = trim(implode(', ', array_filter(array($shipCity, $shipAddress))));

		$person = trim((string)(isset($order['firstname']) ? $order['firstname'] : '') . ' ' . (string)(isset($order['lastname']) ? $order['lastname'] : ''));
		if ($person === '') {
			$person = (string)(isset($order['email']) ? $order['email'] : '');
		}
		if ($person === '') {
			$person = 'Клієнт';
		}

		$storeUrl = (string)(isset($order['store_url']) ? $order['store_url'] : '');
		$fields = array(
			'name'            => '#' . $orderId . ' — ' . $person . ' (' . (string)$settings->get('source_label', 'OpenCart') . ')',
			'Phone'           => self::phone((string)(isset($order['telephone']) ? $order['telephone'] : '')),
			'Email'           => (string)(isset($order['email']) ? $order['email'] : ''),
			'Total'           => round((float)(isset($order['total']) ? $order['total'] : 0) * $rate, 2),
			'Currency'        => $currency,
			'Products'        => implode("\n", $lines),
			'Payment method'  => $paymentName,
			'Shipping method' => $shipName,
			'Address'         => $address,
			'Comment'         => (string)(isset($order['comment']) ? $order['comment'] : ''),
			'Order link'      => $storeUrl,
		);

		// Drop empty strings so NetHunt does not store blank values.
		foreach ($fields as $key => $value) {
			if (is_string($value) && trim($value) === '') {
				unset($fields[$key]);
			}
		}

		return $fields;
	}

	private static function phone($raw) {
		$digits = preg_replace('/\D+/', '', $raw);
		if ($digits === '') {
			return '';
		}
		if (strlen($digits) === 10 && $digits[0] === '0') {
			$digits = '38' . $digits;
		}
		return '+' . $digits;
	}
}
