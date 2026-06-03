<?php

declare(strict_types=1);

namespace Susuerte\Domain;

/**
 * Calculo recursivo de premios acumulados sobre un arbol de niveles.
 *
 * Cada nodo del arbol tiene la forma: ['monto' => float|int, 'hijos' => array]
 *
 * Decision de diseno: NO se usan bucles (for / while / foreach) para recorrer
 * la jerarquia. La unica iteracion permitida es array_map / array_sum, que en
 * PHP son funciones de orden superior implementadas en C y conceptualmente
 * funcionales — no son estructuras de control de flujo del lenguaje.
 *
 * Caso base: un nodo sin hijos contribuye unicamente con su propio monto.
 * Caso recursivo: monto del nodo + suma recursiva de cada hijo.
 */
final class PremioCalculator
{
    /**
     * Suma el monto de todos los nodos de un arbol de premios.
     *
     * @param array<int, array{monto: float|int, hijos: array}> $niveles
     */
    public static function calcularPremioAcumulado(array $niveles): float
    {
        // Caso base: lista vacia → no hay nada que sumar.
        if ($niveles === []) {
            return 0.0;
        }

        // Caso recursivo: por cada nodo, sumar su monto + el acumulado de sus hijos.
        $totalesPorNodo = array_map(
            static fn (array $nodo): float => self::sumarNodo($nodo),
            $niveles,
        );

        return (float) array_sum($totalesPorNodo);
    }

    /**
     * Suma el aporte de un unico nodo: su monto + el total de su subarbol.
     *
     * @param array{monto: float|int, hijos?: array} $nodo
     */
    private static function sumarNodo(array $nodo): float
    {
        $monto = (float) ($nodo['monto'] ?? 0);
        $hijos = $nodo['hijos'] ?? [];

        // Recursion: el subarbol se procesa con la misma funcion publica.
        return $monto + self::calcularPremioAcumulado($hijos);
    }
}
