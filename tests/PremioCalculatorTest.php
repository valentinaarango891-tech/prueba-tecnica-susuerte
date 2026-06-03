<?php

declare(strict_types=1);

namespace Susuerte\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Susuerte\Domain\PremioCalculator;

final class PremioCalculatorTest extends TestCase
{
    #[Test]
    public function arbol_vacio_retorna_cero(): void
    {
        self::assertSame(0.0, PremioCalculator::calcularPremioAcumulado([]));
    }

    #[Test]
    public function nodo_unico_sin_hijos_retorna_su_monto(): void
    {
        $niveles = [
            ['monto' => 500, 'hijos' => []],
        ];

        self::assertSame(500.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }

    #[Test]
    public function ejemplo_del_enunciado_retorna_1850(): void
    {
        $niveles = [
            ['monto' => 1000, 'hijos' => [
                ['monto' => 500, 'hijos' => []],
                ['monto' => 250, 'hijos' => [
                    ['monto' => 100, 'hijos' => []],
                ]],
            ]],
        ];

        self::assertSame(1850.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }

    #[Test]
    public function arbol_plano_con_multiples_raices_suma_correctamente(): void
    {
        $niveles = [
            ['monto' => 10, 'hijos' => []],
            ['monto' => 20, 'hijos' => []],
            ['monto' => 30, 'hijos' => []],
        ];

        self::assertSame(60.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }

    #[Test]
    public function arbol_profundo_lineal_funciona(): void
    {
        // 1 → 2 → 3 → 4 → 5 (cadena de 5 niveles)
        $niveles = [
            ['monto' => 1, 'hijos' => [
                ['monto' => 2, 'hijos' => [
                    ['monto' => 3, 'hijos' => [
                        ['monto' => 4, 'hijos' => [
                            ['monto' => 5, 'hijos' => []],
                        ]],
                    ]],
                ]],
            ]],
        ];

        self::assertSame(15.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }

    #[Test]
    public function montos_decimales_se_suman_correctamente(): void
    {
        $niveles = [
            ['monto' => 100.50, 'hijos' => [
                ['monto' => 49.50, 'hijos' => []],
            ]],
        ];

        self::assertSame(150.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }

    #[Test]
    public function nodo_sin_clave_hijos_se_trata_como_hoja(): void
    {
        // Tolerancia: si por alguna razon el nodo no trae 'hijos',
        // no debe explotar — se trata como hoja.
        $niveles = [
            ['monto' => 42],
        ];

        self::assertSame(42.0, PremioCalculator::calcularPremioAcumulado($niveles));
    }
}
