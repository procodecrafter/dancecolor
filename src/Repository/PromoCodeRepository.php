<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\PromoCode;

final class PromoCodeRepository extends JsonRepository
{
    /** @var array<string, PromoCode>|null */
    private ?array $promoCodesByCode = null;

    public function findByCode(string $code): ?PromoCode
    {
        $promoCodes = $this->allIndexedByCode();
        $normalized = $this->normalizeCode($code);

        return $promoCodes[$normalized] ?? null;
    }

    /**
     * @return array<string, PromoCode>
     */
    public function allIndexedByCode(): array
    {
        if ($this->promoCodesByCode !== null) {
            return $this->promoCodesByCode;
        }

        $this->promoCodesByCode = [];
        foreach ($this->readJsonFile('promo_codes.json') as $row) {
            if (!is_array($row)) {
                continue;
            }

            $promoCode = PromoCode::fromArray($row);
            $this->promoCodesByCode[$this->normalizeCode($promoCode->code)] = $promoCode;
        }

        return $this->promoCodesByCode;
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }
}
