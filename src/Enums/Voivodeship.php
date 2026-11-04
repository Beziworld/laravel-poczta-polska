<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Voivodeships by their GUS (TERYT) code, as expected by getPlacowkiPocztowe.
 */
enum Voivodeship: string
{
    case Dolnoslaskie = '02';
    case KujawskoPomorskie = '04';
    case Lubelskie = '06';
    case Lubuskie = '08';
    case Lodzkie = '10';
    case Malopolskie = '12';
    case Mazowieckie = '14';
    case Opolskie = '16';
    case Podkarpackie = '18';
    case Podlaskie = '20';
    case Pomorskie = '22';
    case Slaskie = '24';
    case Swietokrzyskie = '26';
    case WarminskoMazurskie = '28';
    case Wielkopolskie = '30';
    case Zachodniopomorskie = '32';
}
