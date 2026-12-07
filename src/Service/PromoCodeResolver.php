<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ValidationException;
use App\Model\PromoCode;
use App\Repository\PromoCodeRepository;
use App\Service\Clock\ClockInterface;
use DateTimeImmutable;
use DateTimeZone;

final readonly class PromoCodeResolver
{
    public function __construct(
        private PromoCodeRepository $promoCodeRepository,
        private ClockInterface $clock,
        private string $timezone = 'Europe/Moscow',
    ) {
    }

    public function resolve(string $code, int $goodsAmountBeforePromo): PromoCode
    {
        $promoCode = $this->promoCodeRepository->findByCode($code);
        if ($promoCode === null) {
            throw new ValidationException(
                sprintf('Promo code "%s" was not found.', $code),
                ['promo_code' => $code],
                'PROMO_NOT_FOUND',
            );
        }

        $today = $this->today();
        if ($today < $promoCode->startsAt || $today > $promoCode->endsAt) {
            throw new ValidationException(
                sprintf('Promo code "%s" is not active on %s.', $promoCode->code, $today),
                ['promo_code' => $promoCode->code, 'date' => $today],
                'PROMO_EXPIRED',
            );
        }

        if ($promoCode->minOrderAmount !== null && $goodsAmountBeforePromo < $promoCode->minOrderAmount) {
            throw new ValidationException(
                sprintf(
                    'Promo code "%s" requires minimum order amount of %d.',
                    $promoCode->code,
                    $promoCode->minOrderAmount,
                ),
                [
                    'promo_code' => $promoCode->code,
                    'min_order_amount' => $promoCode->minOrderAmount,
                    'actual_amount' => $goodsAmountBeforePromo,
                ],
                'PROMO_MIN_SUM_NOT_REACHED',
            );
        }

        return $promoCode;
    }

    private function today(): string
    {
        return $this->clock->now()
            ->setTimezone(new DateTimeZone($this->timezone))
            ->format('Y-m-d');
    }
}
