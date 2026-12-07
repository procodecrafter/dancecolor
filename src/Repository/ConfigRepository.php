<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\ShopConfig;

final class ConfigRepository extends JsonRepository
{
    private ?ShopConfig $config = null;

    public function get(): ShopConfig
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $this->config = ShopConfig::fromArray($this->readJsonFile('config.json'));

        return $this->config;
    }
}
