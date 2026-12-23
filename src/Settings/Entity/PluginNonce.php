<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Settings\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'xc_plugin_nonce')]
#[ORM\Index(name: 'idx_xc_plugin_nonce_expires', columns: ['expires_at'])]
class PluginNonce
{
    #[ORM\Id]
    #[ORM\Column(name: 'nonce_hash', type: Types::STRING, length: 64)]
    public string $nonceHash = '';

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $expiresAt;

    public function __construct()
    {
        $this->expiresAt = new \DateTimeImmutable();
    }
}
