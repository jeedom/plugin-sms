<?php

/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* * ***************************Includes********************************* */

require_once __DIR__ . '/smsDaemonOptions.class.php';

class sms extends eqLogic {
	/*     * ***********************Methode static*************************** */

	public static $_encryptConfigKey = array('pin');

	public static function deamon_info() {
		$return = array();
		$return['log'] = 'sms';
		$return['state'] = 'nok';
		$pid_file = jeedom::getTmpFolder('sms') . '/deamon.pid';
		if (file_exists($pid_file)) {
			if (@posix_getsid(trim(file_get_contents($pid_file)))) {
				$return['state'] = 'ok';
			} else {
				@unlink($pid_file);
			}
		}
		$return['launchable'] = 'ok';
		$port = config::byKey('port', 'sms');
		if ($port != 'auto') {
			$port = jeedom::getUsbMapping($port);
			if (!smsDaemonOptions::isSerialDevice($port)) {
				$return['launchable'] = 'nok';
				$return['launchable_message'] = __('Le port n\'est pas configuré', __FILE__);
			}
		}
		return $return;
	}

	public static function deamon_start() {
		self::deamon_stop();
		$deamon_info = self::deamon_info();
		if ($deamon_info['launchable'] != 'ok') {
			throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
		}
		$port = config::byKey('port', 'sms');
		if ($port != 'auto') {
			$port = jeedom::getUsbMapping($port);
		}
		$options = array(
			'device' => $port,
			'loglevel' => log::convertLogLevel(log::getLogLevel('sms')),
			'socketport' => config::byKey('socketport', 'sms'),
			'serialrate' => config::byKey('serial_rate', 'sms'),
			'pin' => config::byKey('pin', 'sms', 'None'),
			'textmode' => config::byKey('text_mode', 'sms') == 1 ? 'yes' : 'no',
			'smsc' => config::byKey('smsc', 'sms', 'None'),
			'cycle' => config::byKey('cycle', 'sms'),
			'callback' => network::getNetworkAccess('internal', 'http:127.0.0.1:port:comp') . '/plugins/sms/core/php/jeeSMS.php',
			'apikey' => jeedom::getApiKey('sms'),
			'pid' => jeedom::getTmpFolder('sms') . '/deamon.pid',
		);
		$options = smsDaemonOptions::normalize($options);
		smsDaemonOptions::validate($options);
		if ($port != 'auto' && !(is_readable($port) && is_writable($port))) {
			// Le port n'est pas accessible (www-data absent du groupe dialout par exemple) :
			// on le donne au groupe de Jeedom plutôt que de l'ouvrir à tous (chmod 777).
			$device = escapeshellarg(realpath($port));
			exec(system::getCmdSudo() . 'chgrp ' . escapeshellarg((string) posix_getegid()) . ' ' . $device . ' && ' . system::getCmdSudo() . 'chmod 660 ' . $device . ' 2>&1', $output, $status);
			if ($status != 0) {
				log::add('sms', 'warning', __('Impossible de restreindre les droits du port série', __FILE__));
			}
		}
		$sms_path = realpath(__DIR__ . '/../../resources/smsd');
		$cmd = system::getCmdPython3(__CLASS__) . ' ' . escapeshellarg($sms_path . '/smsd.py');
		$cmd .= smsDaemonOptions::arguments($options);
		log::add('sms', 'info', 'Lancement démon sms');
		$result = exec($cmd . ' >> ' . escapeshellarg(log::getPathToLog('smsd')) . ' 2>&1 &');
		$i = 0;
		while ($i < 30) {
			$deamon_info = self::deamon_info();
			if ($deamon_info['state'] == 'ok') {
				break;
			}
			sleep(1);
			$i++;
		}
		if ($i >= 30) {
			log::add('sms', 'error', 'Impossible de lancer le démon sms, vérifiez le port', 'unableStartDeamon');
			return false;
		}
		message::removeAll('sms', 'unableStartDeamon');
		return true;
	}

	public static function deamon_stop() {
		$pid_file = jeedom::getTmpFolder('sms') . '/deamon.pid';
		if (file_exists($pid_file)) {
			$pid = intval(trim(file_get_contents($pid_file)));
			system::kill($pid);
		}
		system::kill('smsd.py');
		$socketport = filter_var(config::byKey('socketport', 'sms'), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 65535)));
		if ($socketport !== false) {
			system::fuserk((string) $socketport);
		}
		$port = config::byKey('port', 'sms');
		if ($port != 'auto') {
			$device = jeedom::getUsbMapping($port);
			// fuserk() needs the raw path to detect a device; isSerialDevice() limits it to a real /dev char device.
			if (smsDaemonOptions::isSerialDevice($device)) {
				system::fuserk(realpath($device));
			}
		}
		sleep(1);
	}

	/*     * *********************Methode d'instance************************* */
	public function preSave() {
		if ($this->getConfiguration('allowUnknownOrigin', 0) == 0) {
			$this->setConfiguration('autoAddNewNumber', 0);
		}
	}

	public function postSave() {
		$signal = $this->getCmd(null, 'signal');
		if (!is_object($signal)) {
			$signal = new smsCmd();
			$signal->setEqLogic_id($this->getId());
			$signal->setLogicalId('signal');
			$signal->setIsVisible(0);
			$signal->setName(__('Signal', __FILE__));
		}
		$signal->setType('info');
		$signal->setSubType('numeric');
		$signal->save();

		$sms = $this->getCmd(null, 'sms');
		if (!is_object($sms)) {
			$sms = new smsCmd();
			$sms->setEqLogic_id($this->getId());
			$sms->setLogicalId('sms');
			$sms->setIsVisible(0);
			$sms->setName(__('Message', __FILE__));
		}
		$sms->setType('info');
		$sms->setSubType('string');
		$sms->save();

		$sender = $this->getCmd(null, 'sender');
		if (!is_object($sender)) {
			$sender = new smsCmd();
			$sender->setEqLogic_id($this->getId());
			$sender->setLogicalId('sender');
			$sender->setIsVisible(0);
			$sender->setName(__('Expediteur', __FILE__));
		}
		$sender->setType('info');
		$sender->setSubType('string');
		$sender->save();

		$customNumber = $this->getCmd(null, 'send_to_custom_number');
		if (!is_object($customNumber)) {
			$customNumber = new smsCmd();
			$customNumber->setEqLogic_id($this->getId());
			$customNumber->setLogicalId('send_to_custom_number');
			$customNumber->setIsVisible(0);
			$customNumber->setName(__('Envoyer message à', __FILE__));
			$customNumber->setType('action');
			$customNumber->setSubType('message');
			$customNumber->setDisplay('title_placeholder', __('Numéro', __FILE__));
			$customNumber->save();
		}
	}
}

class smsCmd extends cmd {
	/*     * *************************Attributs****************************** */

	/*     * ***********************Methode static*************************** */

	public static function cleanSMS($_message) {
		$caracteres = array(
			'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', '@' => 'a',
			'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', '€' => 'e',
			'Ì' => 'i', 'Í' => 'i', 'Î' => 'i', 'Ï' => 'i', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
			'Ò' => 'o', 'Ó' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
			'Ù' => 'u', 'Ú' => 'u', 'Û' => 'u', 'Ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'µ' => 'u',
			'Œ' => 'oe', 'œ' => 'oe',
			'$' => 's'
		);
		return preg_replace('#[^A-Za-z0-9 \n\.\'=\*:]+#', '', strtr($_message, $caracteres));
	}

	/**
	 * Normalise la configuration maxChartByMessage.
	 * Une valeur numérique est tronquée à l'entier (comme le faisait str_split),
	 * une valeur invalide (texte, < 1) revient à 140 au lieu de bloquer l'envoi.
	 */
	public static function getMessageLimit($_value) {
		if (is_numeric($_value) && intval($_value) >= 1) {
			return intval($_value);
		}
		log::add('sms', 'warning', __('Nombre de caractères maximum par SMS invalide, utilisation de 140', __FILE__) . ' : ' . json_encode($_value));
		return 140;
	}

	/** Split UTF-8 text by code points, keeping every JSON payload valid. */
	public static function splitMessage($_message, $_limit) {
		$limit = filter_var($_limit, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
		if ($limit === false) {
			throw new InvalidArgumentException('SMS message length must be a positive integer');
		}
		$characters = preg_split('//u', $_message, -1, PREG_SPLIT_NO_EMPTY);
		if ($characters === false) {
			throw new InvalidArgumentException('SMS message must be valid UTF-8');
		}
		if (count($characters) === 0) {
			return array('');
		}
		return array_map(function ($part) { return implode('', $part); }, array_chunk($characters, $limit));
	}

	/*     * *********************Methode d'instance************************* */

	public function dontRemoveCmd() {
		if ($this->getLogicalId() == 'signal') {
			return true;
		}
		return false;
	}

	public function preSave() {
		if ($this->getSubtype() == 'message' && $this->getLogicalId() != 'send_to_custom_number') {
			$this->setDisplay('title_disable', 1);
		}
	}

	public function execute($_options = null) {
		$number = $this->getConfiguration('phonenumber');
		if ($this->getLogicalId() == 'send_to_custom_number' && isset($_options['title'])) {
			$number = $_options['title'];
		}
		if (isset($_options['number'])) {
			$number = $_options['number'];
		}
		if (isset($_options['answer'])) {
			$_options['message'] .= ' (' . implode(';', $_options['answer']) . ')';
		}
		$values = array();
		if (isset($_options['message']) && $_options['message'] != '') {
			$message = trim($_options['message']);
		} else {
			$message = trim($_options['title'] . ' ' . $_options['message']);
		}
		if (config::byKey('text_mode', 'sms') == 1) {
			$message = self::cleanSMS(trim($message), true);
		}
		foreach (self::splitMessage($message, self::getMessageLimit(config::byKey('maxChartByMessage', 'sms'))) as $message_split) {
			$value = json_encode(array('apikey' => jeedom::getApiKey('sms'), 'number' => $number, 'message' => $message_split));
			if ($value === false) {
				throw new InvalidArgumentException('Unable to encode SMS payload as JSON');
			}
			$values[] = $value;
		}
		if (!isset($_options['number'])) {
			$phonenumbers = explode(';', $this->getConfiguration('phonenumber'));
			if (is_array($phonenumbers) && count($phonenumbers) > 1) {
				$tmp_values = array();
				foreach ($values as $value) {
					$value = json_decode($value, true);
					foreach ($phonenumbers as $phonenumber) {
						if (is_array($value)) {
							$tmp_values[] = json_encode(array('apikey' => jeedom::getApiKey('sms'), 'number' => $phonenumber, 'message' => $value['message']));
						}
					}
				}
				$values = $tmp_values;
			}
		}
		foreach ($values as $value) {
			$socket = socket_create(AF_INET, SOCK_STREAM, 0);
			socket_connect($socket, '127.0.0.1', config::byKey('socketport', 'sms'));
			socket_write($socket, $value, strlen($value));
			socket_close($socket);
		}
	}
}
