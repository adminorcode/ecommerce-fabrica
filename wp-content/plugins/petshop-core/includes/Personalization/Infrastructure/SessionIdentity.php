<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Infrastructure;

defined('ABSPATH') || exit;

/**
 * Derives a stable, non-reversible identifier for the current WooCommerce session.
 *
 * The raw session cookie/customer id never reaches the database.
 */
final class SessionIdentity
{
    public static function hash(): ?string
    {
        if (!function_exists('WC')) {
            return null;
        }

        $wc = WC();
        if (!is_object($wc) || !isset($wc->session) || !is_object($wc->session)) {
            return null;
        }

        self::persistGuestCookie($wc->session);

        $customerId = (string) $wc->session->get_customer_id();
        if ($customerId === '') {
            return null;
        }

        return hash_hmac('sha256', $customerId, wp_salt('auth'));
    }

    /**
     * A product page does not write the WooCommerce session cookie. Each
     * admin-ajax call would otherwise mint a new guest id, so the upload token
     * and the later confirm request would not match.
     */
    private static function persistGuestCookie(object $session): void
    {
        if (is_user_logged_in() || headers_sent()) {
            return;
        }
        if (!method_exists($session, 'has_session') || !method_exists($session, 'set_customer_session_cookie')) {
            return;
        }
        if ($session->has_session()) {
            return;
        }

        $session->set_customer_session_cookie(true);
    }

    public static function matchesCurrentSession(?string $cartHash): bool
    {
        if ($cartHash === null || $cartHash === '') {
            return false;
        }

        $current = self::hash();

        return $current !== null && hash_equals($cartHash, $current);
    }
}
