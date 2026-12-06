-- Switch the VIP billing provider from Stripe to Mercado Pago.
-- New rows now default to "mercadopago" and the QR image column holds the base64 PNG returned by
-- Mercado Pago (as a data URI), which does not fit in the previous VARCHAR(512).
ALTER TABLE vip_subscriptions
    MODIFY provider VARCHAR(30) NOT NULL DEFAULT 'mercadopago',
    MODIFY qr_code_png TEXT NULL;
