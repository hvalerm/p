<?php

function coordenadaValida(mixed $valor, float $limite): bool
{
    return (is_string($valor) || is_int($valor) || is_float($valor))
        && is_numeric($valor) && is_finite((float) $valor)
        && (float) $valor >= -$limite && (float) $valor <= $limite;
}

function ubicacionLocalConfigurada(mixed $latitud, mixed $longitud): bool
{
    return coordenadaValida($latitud, 90) && coordenadaValida($longitud, 180);
}

function validarUbicacionAcceso(mixed $latitudLocal, mixed $longitudLocal, mixed $latitud, mixed $longitud, mixed $precision): ?string
{
    if ($latitudLocal === null || $longitudLocal === null) {
        return null;
    }
    if (!ubicacionLocalConfigurada($latitudLocal, $longitudLocal)) {
        return 'El lugar no tiene una ubicación válida configurada. Contacta al anfitrión.';
    }
    if (!coordenadaValida($latitud, 90) || !coordenadaValida($longitud, 180)
        || !(is_string($precision) || is_int($precision) || is_float($precision))
        || !is_numeric($precision) || !is_finite((float) $precision) || (float) $precision < 0) {
        return 'No se pudo verificar tu ubicación. Activa la ubicación y vuelve a intentarlo.';
    }
    $lat1 = deg2rad((float) $latitudLocal);
    $lat2 = deg2rad((float) $latitud);
    $dLat = $lat2 - $lat1;
    $dLon = deg2rad((float) $longitud - (float) $longitudLocal);
    $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
    $distancia = 2 * 6371000 * asin(sqrt(min(1.0, max(0.0, $a))));
    if ($distancia > 50 + (float) $precision) {
        return 'Estás fuera del área permitida. Acércate al lugar e inténtalo nuevamente.';
    }
    return null;
}
