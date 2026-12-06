<?php
namespace Core\Billing;

/**
 * Builds the billing backend described by config/billing.php. When the driver is not "mercadopago"
 * or no access token is set it returns null, which leaves the VIP checkout unavailable while the
 * rest of the API keeps working.
 */
final class BillingGatewayFactory
{
    /**
     * Billing settings, read once from config/billing.php.
     * @return array Values of config/billing.php
     */
    public static function config(): array
    {
        return require dirname(__DIR__, 2) . '/config/billing.php';
    }

    /**
     * @return BillingGateway|null Configured gateway, or null when billing is disabled
     */
    public static function fromConfig(): ?BillingGateway
    {
        $config = self::config();

        if ((string) ($config['driver'] ?? 'mercadopago') !== 'mercadopago') {
            return null;
        }

        $gateway = new MercadoPagoGateway((string) ($config['access_token'] ?? ''));

        return $gateway->isAvailable() ? $gateway : null;
    }
}
