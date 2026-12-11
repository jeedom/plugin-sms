<?php

/** Phone number normalization and exact allow-list matching, independent of the Jeedom runtime. */
class smsPhoneNumber {
	/** Return the number in +<country><number> form, or null when it is not a phone number. */
	public static function normalize($number) {
		if (!is_string($number)) {
			return null;
		}
		$number = preg_replace('/[\s().-]+/', '', trim($number));
		if (strpos($number, '00') === 0) {
			$number = '+' . substr($number, 2);
		} elseif (preg_match('/^0[1-9][0-9]{8}$/D', $number)) {
			// Keep the historical French interpretation of national numbers.
			$number = '+33' . substr($number, 1);
		} elseif (preg_match('/^[1-9][0-9]{9,14}$/D', $number)) {
			// Numéro international transmis par le modem sans « + » (10 à 15 chiffres).
			$number = '+' . $number;
		}
		return preg_match('/^\+[1-9][0-9]{6,14}$/D', $number) ? $number : null;
	}

	/** True when one ';'-separated configured number is exactly the incoming number. */
	public static function isAuthorized($configured, $incoming) {
		$incoming = self::normalize($incoming);
		if ($incoming === null || !is_string($configured)) {
			return false;
		}
		foreach (explode(';', $configured) as $candidate) {
			if (self::normalize($candidate) === $incoming) {
				return true;
			}
			// Compatibilité : un numéro national saisi sans indicatif (0470…, 079…) était accepté
			// quel que soit l'indicatif pays de l'expéditeur. On le garde, mais en correspondance exacte
			// sur le numéro national complet (pas de sous-chaîne).
			$national = self::nationalDigits($candidate);
			if ($national !== null && preg_match('/^\+[1-9][0-9]{0,2}' . $national . '$/D', $incoming)) {
				return true;
			}
		}
		return false;
	}

	/** Chiffres significatifs d'un numéro national saisi sans indicatif (0 suivi de 8 à 11 chiffres), sinon null. */
	private static function nationalDigits($number) {
		if (!is_string($number)) {
			return null;
		}
		$number = preg_replace('/[\s().-]+/', '', trim($number));
		return preg_match('/^0([1-9][0-9]{7,10})$/D', $number, $matches) ? $matches[1] : null;
	}
}
