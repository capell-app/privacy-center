<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Normalizer;

/**
 * One comparable form of an email address, so a requester's address matches the account that
 * holds it however either was typed: trimmed, Unicode-composed (NFC), lower case, with an
 * internationalised domain in its ASCII (punycode) form. Plus addressing is kept, because whether
 * jane+news@ and jane@ reach the same person depends on the mail provider.
 *
 * This is the normalisation Core's keyed identifier hasher applies. Use the hasher's own
 * normalise() once privacy-center requires a Core release that ships it.
 */
final class PrivacyEmailAddress
{
    public static function normalise(string $address): string
    {
        $address = trim($address);
        $composed = Normalizer::normalize($address, Normalizer::FORM_C);
        $address = mb_strtolower(is_string($composed) ? $composed : $address);
        $at = strrpos($address, '@');

        if ($at === false) {
            return $address;
        }

        $domain = substr($address, $at + 1);
        $ascii = $domain === '' ? false : idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        return substr($address, 0, $at + 1) . (is_string($ascii) ? strtolower($ascii) : $domain);
    }

    /**
     * The spellings an account may have stored the address under: as typed, with the domain in
     * its ASCII and its Unicode form, each also Unicode-decomposed. Used only to narrow a database
     * search; the match itself compares normalise() results.
     *
     * @return list<string>
     */
    public static function storedForms(string $address): array
    {
        $typed = mb_strtolower(trim($address));
        $normalised = self::normalise($address);
        $forms = [$typed, $normalised];
        $at = strrpos($normalised, '@');

        if ($at !== false) {
            $unicode = idn_to_utf8(substr($normalised, $at + 1), IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46);

            if (is_string($unicode) && $unicode !== '') {
                $forms[] = substr($normalised, 0, $at + 1) . mb_strtolower($unicode);
            }
        }

        foreach ($forms as $form) {
            $decomposed = Normalizer::normalize($form, Normalizer::FORM_D);

            if (is_string($decomposed)) {
                $forms[] = $decomposed;
            }
        }

        return array_values(array_unique(array_filter($forms, static fn (string $form): bool => $form !== '')));
    }
}
