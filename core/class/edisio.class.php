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
require_once __DIR__ . '/../../../../core/php/core.inc.php';
class edisio extends eqLogic {
	/*     * *************************Attributs****************************** */
	/*     * ***********************Methode static*************************** */
	public static function cronDaily() {
		foreach (eqLogic::byType('edisio') as $eqLogic) {
			$deviceParameter = edisio::devicesParameters($eqLogic->getConfiguration('device'));
			if (isset($deviceParameter['battery_type']) && $eqLogic->getConfiguration('battery_type') != $deviceParameter['battery_type']) {
				$eqLogic->setConfiguration('battery_type', $deviceParameter['battery_type']);
				$eqLogic->save();
			}
		}
	}
	public static function createFromDef($_def) {
		event::add('jeedom::alert', array(
			'level' => 'warning',
			'page' => 'edisio',
			'message' => __('Nouveau module detecté', __FILE__),
		));
		sleep(2);
		$banId = explode(' ', config::byKey('banRfxId', 'edisio'));
		if (in_array($_def['id'], $banId)) {
			event::add('jeedom::alert', array(
				'level' => 'danger',
				'page' => 'edisio',
				'message' => __('Le module a un id banni. Inclusion impossible', __FILE__),
			));
			return false;
		}
		if (!isset($_def['mid']) || !isset($_def['id'])) {
			log::add('edisio', 'error', 'Information manquante pour ajouter l\'équipement : ' . print_r($_def, true));
			event::add('jeedom::alert', array(
				'level' => 'danger',
				'page' => 'edisio',
				'message' => __('Information manquante pour ajouter l\'équipement. Inclusion impossible', __FILE__),
			));
			return false;
		}
		/** @var edisio */
		$eqLogic = edisio::byLogicalId($_def['id'], 'edisio');
		if (!is_object($eqLogic)) {
			$eqLogic = new edisio();
			$eqLogic->setName($_def['id']);
		}
		$eqLogic->setLogicalId($_def['id']);
		$eqLogic->setEqType_name('edisio');
		$eqLogic->setIsEnable(1);
		$eqLogic->setIsVisible(1);
		$eqLogic->setConfiguration('device', $_def['mid']);
		$model = $eqLogic->getModelList();
		if (count($model) > 0) {
			$eqLogic->setConfiguration('iconModel', array_keys($model)[0]);
		}
		$eqLogic->save();
		$eqLogic->applyModuleConfiguration();
		event::add('jeedom::alert', array(
			'level' => 'warning',
			'page' => 'edisio',
			'message' => __('Module inclu avec succès', __FILE__),
		));
		sleep(2);
		return $eqLogic;
	}

	public static function devicesParameters($_device = '') {
		$return = array();
		foreach (ls(__DIR__ . '/../config/devices', '*') as $dir) {
			$path = __DIR__ . '/../config/devices/' . $dir;
			if (!is_dir($path)) {
				continue;
			}
			$files = ls($path, '*.json', false, array('files', 'quiet'));
			foreach ($files as $file) {
				try {
					$content = file_get_contents($path . '/' . $file);
					if (is_json($content)) {
						$return += json_decode($content, true);
					}
				} catch (Exception $e) {
				}
			}
		}
		if (isset($_device) && $_device != '') {
			if (isset($return[$_device])) {
				return $return[$_device];
			}
			return array();
		}
		return $return;
	}

	public static function deamon_info() {
		$return = array();
		$return['log'] = 'edisio';
		$return['state'] = 'nok';
		$pid_file = jeedom::getTmpFolder('edisio') . '/deamon.pid';
		if (file_exists($pid_file)) {
			if (posix_getsid(trim(file_get_contents($pid_file)))) {
				$return['state'] = 'ok';
			} else {
				shell_exec(system::getCmdSudo() . 'rm -rf ' . $pid_file . ' 2>&1 > /dev/null');
			}
		}
		$return['launchable'] = 'ok';
		$port = config::byKey('port', 'edisio');
		if ($port != 'auto') {
			$port = jeedom::getUsbMapping($port);
			if (@!file_exists($port)) {
				$return['launchable'] = 'nok';
				$return['launchable_message'] = __('Le port n\'est pas configuré', __FILE__);
			}
			exec(system::getCmdSudo() . 'chmod 777 ' . $port . ' > /dev/null 2>&1');
		}
		return $return;
	}
	public static function deamon_stop() {
		$pid_file = jeedom::getTmpFolder('edisio') . '/deamon.pid';
		if (file_exists($pid_file)) {
			$pid = intval(trim(file_get_contents($pid_file)));
			system::kill($pid);
		}
		system::kill('edisiod.py');
		system::fuserk(config::byKey('socketport', 'edisio'));
		$port = config::byKey('port', 'edisio');
		if ($port != 'auto') {
			system::fuserk(jeedom::getUsbMapping($port));
		}
	}
	public static function deamon_start() {
		self::deamon_stop();
		$deamon_info = self::deamon_info();
		if ($deamon_info['launchable'] != 'ok') {
			throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
		}
		$port = config::byKey('port', 'edisio');
		if ($port != 'auto') {
			$port = jeedom::getUsbMapping($port);
		}
		$edisio_path = realpath(__DIR__ . '/../../resources/edisiod');
		$cmd = system::getCmdPython3(__CLASS__) . "{$edisio_path}/edisiod.py";
		$cmd .= ' --device ' . $port;
		$cmd .= ' --loglevel ' . log::convertLogLevel(log::getLogLevel('edisio'));
		$cmd .= ' --socketport ' . config::byKey('socketport', 'edisio');
		$cmd .= ' --callback ' . network::getNetworkAccess('internal', 'http:127.0.0.1:port:comp') . '/plugins/edisio/core/php/jeeEdisio.php';
		$cmd .= ' --apikey ' . jeedom::getApiKey('edisio');
		$cmd .= ' --cycle ' . config::byKey('cycle', 'edisio');
		$cmd .= ' --pid ' . jeedom::getTmpFolder('edisio') . '/deamon.pid';
		log::add('edisio', 'info', 'Lancement démon edisiod');
		exec($cmd . ' >> ' . log::getPathToLog('edisio_daemon') . ' 2>&1 &');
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
			log::add('edisio', 'error', 'Impossible de lancer le démon EDISIO, vérifiez la configuration et le log edisiod', 'unableStartDeamon');
			return false;
		}
		message::removeAll('edisio', 'unableStartDeamon');
		sleep(2);
		self::sendIdToDeamon();
		config::save('include_mode', 0, 'edisio');
		log::add('edisio', 'info', 'Démon EDISIO lancé');
		return true;
	}

	public static function sendIdToDeamon() {
		/** @var edisio */
		foreach (self::byType('edisio') as $eqLogic) {
			$eqLogic->allowDevice();
			// Laisse au serveur socket du démon (une connexion à la fois) le temps de traiter l'envoi
			usleep(50000);
		}
	}

	/**
	 * Envoie une commande JSON au démon edisiod par son socket local (la clé API est ajoutée ici).
	 * Retourne false (et journalise au niveau $_logLevel) si le démon est injoignable.
	 */
	public static function sendToDeamon($_data, $_logLevel = 'error') {
		$socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
		if ($socket === false) {
			log::add('edisio', $_logLevel, 'Impossible de créer la socket : ' . socket_strerror(socket_last_error()));
			return false;
		}
		socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array('sec' => 2, 'usec' => 0));
		if (@socket_connect($socket, '127.0.0.1', config::byKey('socketport', 'edisio')) === false) {
			log::add('edisio', $_logLevel, 'Impossible de se connecter au démon Edisio : ' . socket_strerror(socket_last_error($socket)));
			socket_close($socket);
			return false;
		}
		$_data['apikey'] = jeedom::getApiKey('edisio');
		$message = json_encode($_data);
		$result = @socket_write($socket, $message, strlen($message));
		socket_close($socket);
		if ($result !== strlen($message)) {
			log::add('edisio', $_logLevel, 'Erreur lors de l\'envoi au démon Edisio');
			return false;
		}
		return true;
	}

	public static function changeIncludeState($_state) {
		self::sendToDeamon(array('cmd' => 'include_mode', 'state' => $_state));
	}

	/*     * *********************Methode d'instance************************* */
	/**
	 * Images disponibles pour un modèle, lues dans core/config/devices/<code>/
	 * (le dossier porte le code du modèle).
	 * Clés au format '<code>/<image sans .jpg>', comme la configuration 'iconModel'.
	 */
	public function getModelList($_conf = '') {
		if ($_conf == '') {
			$_conf = $this->getConfiguration('device');
		}
		$modelList = array();
		if (!preg_match('/^[0-9A-Fa-f]+$/', $_conf)) {
			return $modelList;
		}
		$dirPath = __DIR__ . '/../config/devices/' . $_conf;
		if (!is_dir($dirPath)) {
			return $modelList;
		}
		$currentIcon = $this->getConfiguration('iconModel');
		if (file_exists($dirPath . '/' . $_conf . '.jpg')) {
			$key = $_conf . '/' . $_conf;
			$modelList[$key] = array(
				'value' => __('Défaut', __FILE__),
				'selected' => ($key == $currentIcon) ? 1 : 0,
			);
		}
		$replace = array(
			$_conf => '',
			'.jpg' => '',
			'_' => ' ',
		);
		foreach (ls($dirPath, $_conf . '_*.jpg', false, array('files', 'quiet')) as $imgname) {
			$key = $_conf . '/' . str_replace('.jpg', '', $imgname);
			$modelList[$key] = array(
				'value' => ucfirst(trim(str_replace(array_keys($replace), $replace, $imgname))),
				'selected' => ($key == $currentIcon) ? 1 : 0,
			);
		}
		return $modelList;
	}

	public function preRemove() {
		$this->disallowDevice();
	}

	public function preInsert() {
		if ($this->getLogicalId() == '') {
			for ($i = 0; $i < 20; $i++) {
				$logicalId = strtoupper(str_pad(dechex(mt_rand()), 8, '0', STR_PAD_LEFT));
				$result = eqLogic::byLogicalId($logicalId, 'edisio');
				if (!is_object($result)) {
					$this->setLogicalId($logicalId);
					break;
				}
			}
			$this->allowDevice();
		}
	}

	public function postSave() {
		if ($this->getConfiguration('applyDevice') != $this->getConfiguration('device')) {
			$this->applyModuleConfiguration();
		} else {
			$this->allowDevice();
		}
	}

	public function postUpdate() {
		if ($this->getConfiguration('applyDevice') != $this->getConfiguration('device')) {
			$this->applyModuleConfiguration();
		}
	}

	public function allowDevice() {
		self::sendToDeamon(array('cmd' => 'add', 'device' => array('id' => $this->getLogicalId())), 'warning');
	}

	public function disallowDevice() {
		if ($this->getLogicalId() == '') {
			return;
		}
		self::sendToDeamon(array('cmd' => 'remove', 'device' => array('id' => $this->getLogicalId())), 'warning');
	}

	public function applyModuleConfiguration() {
		$this->setConfiguration('applyDevice', $this->getConfiguration('device'));
		$this->save();
		if ($this->getConfiguration('device') == '') {
			return true;
		}
		$device = self::devicesParameters($this->getConfiguration('device'));
		if (!is_array($device)) {
			return true;
		}
		$this->import($device);
	}

	public function getImage() {
		$device = $this->getConfiguration('device');
		foreach (array($this->getConfiguration('iconModel'), $device . '/' . $device) as $image) {
			if ($image != '' && $image != '/' && file_exists(__DIR__ . '/../config/devices/' . $image . '.jpg')) {
				return 'plugins/edisio/core/config/devices/' . $image . '.jpg';
			}
		}
		return 'plugins/edisio/plugin_info/edisio_icon.png';
	}

	/*     * **********************Getteur Setteur*************************** */
}
class edisioCmd extends cmd {
	/*     * *************************Attributs****************************** */
	/*     * ***********************Methode static*************************** */
	/*     * *********************Methode d'instance************************* */
	public function execute($_options = null) {
		if ($this->getType() != 'action') {
			return;
		}
		$eqLogic = $this->getEqLogic();
		$logicalId = ($this->getConfiguration('id') != '') ? $this->getConfiguration('id') : $eqLogic->getLogicalId();
		$value = trim(str_replace("#ID#", $logicalId, $this->getLogicalId()));
		$group = $this->getConfiguration('group', '01');
		if (strlen($group) == 1) {
			$group = '0' . $group;
		}
		$value = trim(str_replace("#GROUP#", $group, $value));
		switch ($this->getSubType()) {
			case 'slider':
				$hexvalue = strtoupper(dechex(intval($_options['slider'])));
				if (strlen($hexvalue) < 2) {
					$hexvalue = '0' . $hexvalue;
				}
				if ($hexvalue != '00') {
					$value = str_replace('#slider#', $hexvalue, $value);
				} else {
					$value = str_replace('04#slider#', '02', $value);
				}
				break;
			case 'color':
				$value = str_replace('#color#', $_options['color'], $value);
				break;
		}
		$values = explode('&&', trim($value, '$'));
		edisio::sendToDeamon(array('cmd' => 'send', 'data' => $values));
	}
	/*     * **********************Getteur Setteur*************************** */
}
