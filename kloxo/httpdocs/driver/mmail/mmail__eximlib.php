<?php
declare(strict_types=1);

/**
 * Domain mail (mmail) → kloxo-mail domain:add + DKIM maps.
 * DNS SPF/DKIM/DMARC are synced from Domain::generateDomainKey / postAdd.
 */
class Mmail__Exim extends lxDriverClass
{
	function dbactionAdd()
	{
		$domain = (string) ($this->main->nname ?? '');
		if ($domain === '') {
			return;
		}
		$dkim = true;
		try {
			$flag = db_get_value('servermail', (string) ($this->main->syncserver ?? 'localhost'), 'domainkey_flag');
			$dkim = isOn($flag) || $flag === '' || $flag === null;
		} catch (Throwable $e) {
			$dkim = true;
		}
		$r = KloxoMail::ensureDomain($domain, $dkim);
		if (empty($r['ok'])) {
			$msg = 'Could not provision mail domain: ' . (string) ($r['err'] ?? 'kloxo-mail failed');
			throw class_exists('lxException') ? new lxException($msg, '', $domain) : new RuntimeException($msg);
		}
	}

	function dbactionDelete()
	{
		$domain = (string) ($this->main->nname ?? '');
		if ($domain === '') {
			return;
		}
		KloxoMail::run(['domain:del', $domain]);
	}

	function dbactionUpdate($subaction)
	{
	}

	/**
	 * Called from Domain::generateDomainKey via rl_exec_in_driver.
	 * Returns the public key material for legacy callers; DNS sync uses dns:records.
	 *
	 * @return string
	 */
	function generateDKey($domain)
	{
		$domain = strtolower(trim((string) $domain));
		if ($domain === '') {
			return '';
		}
		KloxoMail::ensureDomain($domain, true);
		$show = KloxoMail::run(['dkim:show', $domain]);
		if (empty($show['ok'])) {
			return '';
		}
		$txt = (string) ($show['data']['txt'] ?? '');
		// Legacy addDomainKey expected bare RSA "p=" payload; prefer full TXT for new sync path.
		if ($txt !== '' && preg_match('/\bp=([A-Za-z0-9+\/=]+)/', $txt, $m) === 1) {
			return $m[1];
		}

		return $txt;
	}
}
