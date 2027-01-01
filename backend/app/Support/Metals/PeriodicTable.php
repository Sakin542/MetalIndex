<?php

namespace App\Support\Metals;

/** The 118 elements, read from the table of abridged standard atomic weights of IUPAC/CIAAW. The place in the list is the atomic number. */
final class PeriodicTable
{
    public const SOURCE = ['source_name' => 'IUPAC/CIAAW, Abridged standard atomic weights', 'source_url' => 'https://ciaaw.org/abridged-atomic-weights.htm', 'source_version' => '2024', 'checked_on' => '2027-01-01'];

    /** symbol, name in lower case */
    private const ELEMENTS = [
        ['H', 'hydrogen'], ['He', 'helium'], ['Li', 'lithium'], ['Be', 'beryllium'], ['B', 'boron'], ['C', 'carbon'],
        ['N', 'nitrogen'], ['O', 'oxygen'], ['F', 'fluorine'], ['Ne', 'neon'], ['Na', 'sodium'], ['Mg', 'magnesium'],
        ['Al', 'aluminium'], ['Si', 'silicon'], ['P', 'phosphorus'], ['S', 'sulfur'], ['Cl', 'chlorine'], ['Ar', 'argon'],
        ['K', 'potassium'], ['Ca', 'calcium'], ['Sc', 'scandium'], ['Ti', 'titanium'], ['V', 'vanadium'], ['Cr', 'chromium'],
        ['Mn', 'manganese'], ['Fe', 'iron'], ['Co', 'cobalt'], ['Ni', 'nickel'], ['Cu', 'copper'], ['Zn', 'zinc'],
        ['Ga', 'gallium'], ['Ge', 'germanium'], ['As', 'arsenic'], ['Se', 'selenium'], ['Br', 'bromine'], ['Kr', 'krypton'],
        ['Rb', 'rubidium'], ['Sr', 'strontium'], ['Y', 'yttrium'], ['Zr', 'zirconium'], ['Nb', 'niobium'], ['Mo', 'molybdenum'],
        ['Tc', 'technetium'], ['Ru', 'ruthenium'], ['Rh', 'rhodium'], ['Pd', 'palladium'], ['Ag', 'silver'], ['Cd', 'cadmium'],
        ['In', 'indium'], ['Sn', 'tin'], ['Sb', 'antimony'], ['Te', 'tellurium'], ['I', 'iodine'], ['Xe', 'xenon'],
        ['Cs', 'caesium'], ['Ba', 'barium'], ['La', 'lanthanum'], ['Ce', 'cerium'], ['Pr', 'praseodymium'], ['Nd', 'neodymium'],
        ['Pm', 'promethium'], ['Sm', 'samarium'], ['Eu', 'europium'], ['Gd', 'gadolinium'], ['Tb', 'terbium'], ['Dy', 'dysprosium'],
        ['Ho', 'holmium'], ['Er', 'erbium'], ['Tm', 'thulium'], ['Yb', 'ytterbium'], ['Lu', 'lutetium'], ['Hf', 'hafnium'],
        ['Ta', 'tantalum'], ['W', 'tungsten'], ['Re', 'rhenium'], ['Os', 'osmium'], ['Ir', 'iridium'], ['Pt', 'platinum'],
        ['Au', 'gold'], ['Hg', 'mercury'], ['Tl', 'thallium'], ['Pb', 'lead'], ['Bi', 'bismuth'], ['Po', 'polonium'],
        ['At', 'astatine'], ['Rn', 'radon'], ['Fr', 'francium'], ['Ra', 'radium'], ['Ac', 'actinium'], ['Th', 'thorium'],
        ['Pa', 'protactinium'], ['U', 'uranium'], ['Np', 'neptunium'], ['Pu', 'plutonium'], ['Am', 'americium'], ['Cm', 'curium'],
        ['Bk', 'berkelium'], ['Cf', 'californium'], ['Es', 'einsteinium'], ['Fm', 'fermium'], ['Md', 'mendelevium'], ['No', 'nobelium'],
        ['Lr', 'lawrencium'], ['Rf', 'rutherfordium'], ['Db', 'dubnium'], ['Sg', 'seaborgium'], ['Bh', 'bohrium'], ['Hs', 'hassium'],
        ['Mt', 'meitnerium'], ['Ds', 'darmstadtium'], ['Rg', 'roentgenium'], ['Cn', 'copernicium'], ['Nh', 'nihonium'], ['Fl', 'flerovium'],
        ['Mc', 'moscovium'], ['Lv', 'livermorium'], ['Ts', 'tennessine'], ['Og', 'oganesson'],
    ];

    /** @return array<string, int> symbol => atomic number */
    public static function numbers(): array
    {
        static $numbers = null;

        return $numbers ??= array_map(fn (int $place) => $place + 1, array_flip(array_column(self::ELEMENTS, 0)));
    }

    public static function number(string $symbol): ?int
    {
        return self::numbers()[$symbol] ?? null;
    }

    /** The atomic number of the element with this English name. */
    public static function numberOfName(string $name): ?int
    {
        $place = array_search(mb_strtolower(trim($name)), array_column(self::ELEMENTS, 1), true);

        return $place === false ? null : $place + 1;
    }

    public static function name(int $number): string
    {
        return self::ELEMENTS[$number - 1][1];
    }

    /** @return list<array{number: int, symbol: string, name: string}> */
    public static function all(): array
    {
        return array_map(fn (array $element, int $place) => ['number' => $place + 1, 'symbol' => $element[0], 'name' => $element[1]], self::ELEMENTS, array_keys(self::ELEMENTS));
    }
}
