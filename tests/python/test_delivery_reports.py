"""Check that delivery reports are only requested when GsmModem asks for them."""
import ast
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

DAEMON = Path(__file__).resolve().parents[2] / 'resources' / 'smsd'
sys.path.insert(0, str(DAEMON))
from gsmmodem.modem import GsmModem  # noqa: E402

TP_SRR = 0x20  # TP-Status-Report-Request bit of the SMS-SUBMIT first octet


def sent_pdus(requestDelivery):
    modem = GsmModem('/dev/null', requestDelivery=requestDelivery)
    modem.smsTextMode = False
    modem._smsEncoding = 'GSM'
    pdus = []

    def write(data, *args, **kwargs):
        if kwargs.get('writeTerm'):
            pdus.append(bytes.fromhex(data))
            return ['+CMGS: 1', 'OK']
        return ['OK']

    with patch.object(modem, 'write', side_effect=write):
        modem.sendSms('+33600000000', 'test')
    return pdus


def first_octet(pdu):
    # Skip the SMSC address: its length byte, then that many bytes.
    return pdu[1 + pdu[0]]


class DeliveryReportTest(unittest.TestCase):
    def test_pdu_requests_report_by_default(self):
        self.assertTrue(first_octet(sent_pdus(True)[0]) & TP_SRR)

    def test_pdu_does_not_request_report_when_disabled(self):
        self.assertFalse(first_octet(sent_pdus(False)[0]) & TP_SRR)

    def test_daemon_disables_delivery_reports(self):
        tree = ast.parse((DAEMON / 'smsd.py').read_text())
        calls = [node for node in ast.walk(tree)
                 if isinstance(node, ast.Call) and getattr(node.func, 'id', None) == 'GsmModem']
        self.assertEqual(len(calls), 1)
        keywords = {kw.arg: kw.value for kw in calls[0].keywords}
        self.assertIs(keywords['requestDelivery'].value, False)


if __name__ == '__main__':
    unittest.main()
