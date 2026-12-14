<?php

namespace App\Support;

/**
 * Contas e formatação de valores em centavos inteiros. A formatação é usada
 * em PDFs e e-mails (o front usa `formatMoney`, de `@/lib/masks`).
 */
final class MoneyHelper
{
    public static function format(?int $cents): string
    {
        return 'R$ '.number_format(($cents ?? 0) / 100, 2, ',', '.');
    }

    /**
     * Aplica um percentual (ex.: 3 = 3%) sobre centavos, arredondando só no fim.
     */
    public static function percentOf(int $cents, float|string $rate): int
    {
        return (int) round($cents * (float) $rate / 100);
    }

    /**
     * Converte reais com casas decimais (ex.: retorno de API) para centavos.
     */
    public static function fromReais(float|int|string|null $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    /**
     * Bruto de uma linha: quantidade × preço unitário, arredondado meio para
     * cima, sem float (P-04). A quantidade chega como string decimal com até
     * duas casas (ex.: `"1.5"` ou `"2"`), já normalizada por quem chama.
     *
     * Limites que mantêm a conta em `int`: quantidade até 99.999,99 e preço
     * até 100.000.000 centavos (o produto fica abaixo de 10^15).
     */
    public static function lineGross(string $quantity, int $unitPriceCents): int
    {
        [$integerPart, $decimalPart] = array_pad(explode('.', $quantity, 2), 2, '');

        $hundredths = (int) $integerPart * 100 + (int) str_pad($decimalPart, 2, '0');

        return intdiv($hundredths * $unitPriceCents + 50, 100);
    }
}
