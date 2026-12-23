<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Settings\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'xc_webspace_settings')]
class WebspaceSettings
{
    #[ORM\Id]
    #[ORM\Column(name: 'webspace', type: Types::STRING, length: 64)]
    public string $webspace = '';

    #[ORM\Column(name: 'shop_key_encrypted', type: Types::TEXT, nullable: true)]
    public ?string $shopKeyEncrypted = null;

    #[ORM\Column(name: 'shop_key_hash', type: Types::STRING, length: 64, nullable: true)]
    public ?string $shopKeyHash = null;

    #[ORM\Column(name: 'plugin_secret_encrypted', type: Types::TEXT, nullable: true)]
    public ?string $pluginSecretEncrypted = null;

    #[ORM\Column(name: 'widget_enabled', type: Types::BOOLEAN, nullable: true)]
    public ?bool $widgetEnabled = null;

    #[ORM\Column(name: 'exclude_paths', type: Types::TEXT, nullable: true)]
    public ?string $excludePaths = null;

    #[ORM\Column(name: 'consent_required', type: Types::BOOLEAN, nullable: true)]
    public ?bool $consentRequired = null;

    #[ORM\Column(name: 'consent_cookie', type: Types::STRING, length: 100, nullable: true)]
    public ?string $consentCookie = null;

    /**
     * Set by Disconnect: the webspace has no connection, even when the configuration supplies a shop key.
     */
    #[ORM\Column(name: 'disconnected', type: Types::BOOLEAN, nullable: true)]
    public ?bool $disconnected = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'updated_by', type: Types::STRING, length: 180, nullable: true)]
    public ?string $updatedBy = null;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
