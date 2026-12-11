<?php
// Exact allow-list matching; no Jeedom instance required.
require_once __DIR__ . '/../../core/class/smsPhoneNumber.class.php';

function check($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

foreach (array('06 12 34 56 78', '+33 (6) 12-34-56-78', '0033612345678', '33612345678', '+33612345678') as $number) {
	check(smsPhoneNumber::isAuthorized($number, '+33612345678'), 'French format: ' . $number);
	check(smsPhoneNumber::isAuthorized('+33612345678', $number), 'Incoming French format: ' . $number);
}
check(smsPhoneNumber::isAuthorized('+442071234567; +33612345678', '00442071234567'), 'International list');
// Substring matching used to accept these.
foreach (array('+336123456789', '+3361234567', '612345678', '', '1234', '+44612345678') as $number) {
	check(!smsPhoneNumber::isAuthorized('+33612345678', $number), 'Reject partial or different sender: ' . $number);
}
check(!smsPhoneNumber::isAuthorized('prefix+33612345678suffix', '+33612345678'), 'Reject malformed configuration');
check(!smsPhoneNumber::isAuthorized('+33612345678;+33698765432', '+3361234567'), 'Reject prefix of a configured number');
foreach (array('Bouygues', '614', 'BOUYGUESTEL', '12345678901A', '36179') as $sender) {
	check(smsPhoneNumber::normalize($sender) === null, 'Service sender is not a phone number: ' . $sender);
}
// Numéros nationaux hors France saisis sans indicatif : toujours acceptés, en correspondance exacte.
check(smsPhoneNumber::isAuthorized('0470 12 34 56', '+32470123456'), 'Belgian national number');
check(smsPhoneNumber::isAuthorized('079 123 45 67', '+41791234567'), 'Swiss national number');
check(smsPhoneNumber::isAuthorized('0612345678', '+33612345678'), 'French national number');
check(smsPhoneNumber::isAuthorized('+33612345678;0470123456', '+32470123456'), 'National number in a list');
check(!smsPhoneNumber::isAuthorized('0470123456', '+3247012345'), 'Reject shorter number');
check(!smsPhoneNumber::isAuthorized('0470123456', '+324701234567'), 'Reject longer number');
check(!smsPhoneNumber::isAuthorized('0470123456', '+1234470123456'), 'Reject 4-digit country code');
check(smsPhoneNumber::isAuthorized('02 123 45 67', '+3221234567'), 'Belgian landline (9 digits)');
check(!smsPhoneNumber::isAuthorized('0123456', '+33123456'), 'Reject too short national number');
check(smsPhoneNumber::isAuthorized('+3221234567', '3221234567'), '10-digit international number without +');
echo "Phone numbers: all checks passed\n";
