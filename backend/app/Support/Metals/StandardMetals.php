<?php

namespace App\Support\Metals;

/**
 * The standard metals: 12 elements, and chromium VI as a form of chromium. Every value was
 * read in the source named beside it; what no source confirmed is left out and shown as
 * "Not set". Which pages were read, and what is missing: METALS.md.
 */
final class StandardMetals
{
    public const CHECKED_ON = '2027-01-01';

    private const PUBCHEM = ['PubChem, U.S. National Library of Medicine', 'https://pubchem.ncbi.nlm.nih.gov/compound/', null];

    private const IARC = ['IARC Monographs, List of Classifications', 'https://monographs.iarc.who.int/list-of-classifications', 'Volumes 1–143, updated 2026-12-04'];

    private const WHO_1996 = ['WHO, Trace elements in human nutrition and health', 'https://www.who.int/publications/i/item/9241561734', '1996'];

    private const GDWQ = ['WHO, Guidelines for drinking-water quality, chemical fact sheets', 'https://cdn.who.int/media/docs/default-source/wash-documents/water-safety-and-quality/dwq-guidelines-4/gdwq_4ed_with_third-addenda_chemical-fact-sheets.pdf?sfvrsn=77d972e1_5', '4th edition with the first, second and third addenda'];

    private const WHO_IRON = ['WHO, Iron in Drinking-water', 'https://cdn.who.int/media/docs/default-source/wash-documents/wash-chemicals/iron-bd.pdf?sfvrsn=8bde1f09_4', '2003'];

    private const UNITS = [
        'groundwater' => ['unit' => 'mg/L', 'basis' => null], 'surface_water' => ['unit' => 'mg/L', 'basis' => null],
        'soil' => ['unit' => 'mg/kg', 'basis' => 'dry'], 'sediment' => ['unit' => 'mg/kg', 'basis' => 'dry'],
    ];

    /** Weights that earlier versions of MetalIndex stored. Another number was typed by a person and stays. */
    public const OLD_WEIGHTS = ['Pb' => '207.2000', 'Cd' => '112.4140', 'Cr' => '51.9961', 'CrVI' => '51.9961', 'As' => '74.9216', 'Hg' => '200.5920', 'Ni' => '58.6934', 'Cu' => '63.5460', 'Zn' => '65.3800', 'Fe' => '55.8450', 'Mn' => '54.9380', 'Co' => '58.9332', 'Mo' => '95.9500'];

    /** @return list<array{symbol: string, name: string, name_bn: string, atomic_number: int|null, type: string, chemical_group: string, parent: string|null, default_units: array<string, mixed>, values: list<array<string, mixed>>}> */
    public static function all(): array
    {
        $atsdr = fn (int $faq, int $substance, string $year) => ['ATSDR, ToxFAQs', "https://wwwn.cdc.gov/TSP/ToxFAQs/ToxFAQsDetails.aspx?faqid={$faq}&toxid={$substance}", $year];
        $chromium = $atsdr(61, 17, '2016');

        return [
            self::metal('Pb', 'Lead', 'সীসা', 82, '207.2', '7439-92-1', 5352425, 'Post-transition metal', role: ['not_known', null, self::WHO_1996],
                text: ['Found in small amounts in the Earth\'s crust.', 'Batteries, ammunition, solder and pipes.', 'Affects the nervous system, the kidneys and blood pressure and can cause anemia. Children are more vulnerable than adults.', $atsdr(93, 22, '2020')],
                iarc: [['Lead', '2B', 'Volumes 23, Sup 7'], ['Lead compounds, inorganic', '2A', 'Volumes Sup 7, 87'], ['Lead compounds, organic', '3', 'Volumes 23, Sup 7, 87']]),
            self::metal('Cd', 'Cadmium', 'ক্যাডমিয়াম', 48, '112.41', '7440-43-9', 23973, 'Transition metal', role: ['not_known', null, self::WHO_1996],
                text: ['In minerals, together with zinc, copper or lead.', 'Batteries, pigments, plastics and solar panels.', 'Can damage the kidneys and the lungs and make bones brittle.', $atsdr(47, 15, '2026')],
                iarc: [['Cadmium and cadmium compounds', '1', 'Volumes 58, 100C']]),
            self::metal('Cr', 'Chromium (total)', 'ক্রোমিয়াম (মোট)', 24, '51.996', '7440-47-3', 23976, 'Transition metal', role: ['essential', 'As chromium(III) only.', $chromium],
                text: ['In rocks and soil.', 'Steel, chrome plating, dyes and leather tanning.', 'Depends on the form: chromium(III) is much less toxic than chromium(VI).', $chromium],
                iarc: [['Chromium, metallic', '3', 'Volumes Sup 7, 49'], ['Chromium (III) compounds', '3', 'Volume 49']]),
            // Not an element of its own: no atomic number. Its molar mass is that of the chromium ion.
            [...self::metal('CrVI', 'Chromium VI (hexavalent)', 'ক্রোমিয়াম VI (হেক্সাভ্যালেন্ট)', null, '51.996', '18540-29-9', 29131, 'Transition metal', role: null,
                text: [null, 'Chrome plating, dyes, leather tanning and wood preserving.', 'Irritates the nose and airways and causes skin ulcers. In animals: stomach ulcers and anemia.', $chromium],
                iarc: [['Chromium (VI) compounds', '1', 'Volumes Sup 7, 49, 100C']]), 'parent' => 'Cr'],
            self::metal('As', 'Arsenic', 'আর্সেনিক', 33, '74.922', '7440-38-2', 5359596, 'Metalloid', role: ['not_known', null, self::GDWQ],
                text: ['In soil and minerals.', 'Wood preservatives and pesticides.', 'Causes skin changes, damages blood vessels and can lead to an abnormal heart rhythm.', $atsdr(19, 3, '2015')],
                iarc: [['Arsenic and inorganic arsenic compounds', '1', 'Volumes 23, Sup 7, 100C']]),
            self::metal('Hg', 'Mercury', 'পারদ', 80, '200.59', '7439-97-6', 23931, 'Transition metal', role: ['not_known', null, self::WHO_1996],
                text: ['Occurs naturally in the environment.', 'Electronics, lighting, chlorine production and dental fillings.', 'Affects the nervous system and the kidneys. Methylmercury can harm unborn children.', $atsdr(113, 24, '2024')],
                iarc: [['Mercury and inorganic mercury compounds', '3', 'Volume 58'], ['Methylmercury compounds', '2B', 'Volume 58']]),
            self::metal('Ni', 'Nickel', 'নিকেল', 28, '58.693', '7440-02-0', 935, 'Transition metal', role: ['not_known', 'The same source lists nickel as probably essential.', self::WHO_1996],
                text: ['In groundwater where the rock contains nickel.', 'Stainless steel, alloys and plated taps.', 'Can cause allergic reactions of the skin and the airways.', self::GDWQ],
                iarc: [['Nickel, metallic', '2B', 'Volumes Sup 7, 49'], ['Nickel compounds', '1', 'Volumes Sup 7, 49, 100C']]),
            self::metal('Cu', 'Copper', 'তামা', 29, '63.546', '7440-50-8', 23978, 'Transition metal', role: ['essential', null, $atsdr(205, 37, '2024')],
                text: ['In rocks and soil.', 'Wiring, plumbing, pesticides and smelting.', 'High amounts cause vomiting and stomach pain, and over time damage the liver and the kidneys.', $atsdr(205, 37, '2024')]),
            self::metal('Zn', 'Zinc', 'দস্তা', 30, '65.38', '7440-66-6', 23994, 'Transition metal', role: ['essential', null, $atsdr(301, 54, '2014')],
                text: ['In the Earth\'s crust.', 'Coatings against rust, batteries, mining and steel production.', 'High amounts cause stomach cramps, nausea and anemia. Breathing its fumes can cause metal fume fever.', $atsdr(301, 54, '2014')]),
            self::metal('Fe', 'Iron', 'লোহা', 26, '55.845', '7439-89-6', 23925, 'Transition metal', role: ['essential', null, self::GDWQ],
                text: ['About 5% of the Earth\'s crust.', 'Iron pipes and water treatment.', 'Very high doses are poisonous. In some disorders the body stores too much iron.', self::WHO_IRON],
                iarc: [['Ferric oxide', '3', 'Volumes 1, Sup 7']]),
            self::metal('Mn', 'Manganese', 'ম্যাঙ্গানিজ', 25, '54.938', '7439-96-5', 23930, 'Transition metal', role: ['essential', null, $atsdr(101, 23, '2014')],
                text: ['In rocks and in food.', 'Steel production and a petrol additive.', 'High amounts affect the nervous system (manganism) and irritate the lungs.', $atsdr(101, 23, '2014')]),
            self::metal('Co', 'Cobalt', 'কোবাল্ট', 27, '58.933', '7440-48-4', 104730, 'Transition metal', role: ['essential', 'Only as part of vitamin B12.', $atsdr(372, 64, '2024')],
                text: ['In rocks and soil.', 'Alloys, magnets and pigments.', 'Can damage the lungs, affect the blood and the thyroid and irritate the skin.', $atsdr(372, 64, '2024')],
                iarc: [['Cobalt metal (without tungsten carbide or other metal alloys)', '2A', 'Volumes 52, 86, 131'], ['Soluble cobalt(II) salts', '2A', 'Volumes 52, 86, 131'], ['Cobalt(II) oxide', '2B', 'Volumes 52, 131']]),
            self::metal('Mo', 'Molybdenum', 'মলিবডেনাম', 42, '95.95', '7439-98-7', 23932, 'Transition metal', role: ['essential', null, $atsdr(1499, 289, '2020')],
                text: ['In minerals.', 'Steel, catalysts and mining.', 'Its dust can cause lung problems. In animals it damages the kidneys and the liver.', $atsdr(1499, 289, '2020')],
                iarc: [['Molybdenum trioxide', '2B', 'Volume 118']]),
        ];
    }

    /**
     * @param  array{0: string, 1: string|null, 2: array<int, string|null>}|null  $role
     * @param  array{0: string|null, 1: string, 2: string, 3: array<int, string|null>}  $text  natural sources, industrial sources, health effects, source
     * @param  list<array{string, string, string}>  $iarc  the exact form, its group, the volumes
     */
    private static function metal(string $symbol, string $name, string $bangla, ?int $number, string $weight, string $cas, int $compound, string $group, ?array $role, array $text, array $iarc = []): array
    {
        $pubchem = [self::PUBCHEM[0], self::PUBCHEM[1].$compound, '2027']; // PubChem has no versions: the year it was read
        $ciaaw = array_values(array_slice(PeriodicTable::SOURCE, 0, 3));
        $rows = [
            $number === null ? null : self::row('atomic_number', (string) $number, $ciaaw),
            self::row('cas_number', $cas, $pubchem),
            self::row('atomic_weight', $weight, $number === null ? $pubchem : $ciaaw, unit: 'g/mol'),
            $role === null ? null : self::row('role', $role[0], $role[2], $role[1]),
            $text[0] === null ? null : self::row('natural_sources', $text[0], $text[3]),
            self::row('industrial_sources', $text[1], $text[3]),
            self::row('health_effects', $text[2], $text[3]),
            ...array_map(fn (array $one) => self::row('iarc_group', $one[1], self::IARC, $one[2], $one[0]), $iarc),
        ];

        return [
            'symbol' => $symbol, 'name' => $name, 'name_bn' => $bangla, 'atomic_number' => $number, 'type' => $group === 'Metalloid' ? 'metalloid' : 'metal',
            'chemical_group' => $group, 'parent' => null, 'default_units' => self::UNITS, 'values' => array_values(array_filter($rows)),
        ];
    }

    /** @param  array<int, string|null>  $source */
    private static function row(string $field, string $value, array $source, ?string $note = null, string $subject = '', ?string $unit = null): array
    {
        return ['field' => $field, 'subject' => $subject, 'value' => $value, 'unit' => $unit, 'note' => $note, 'source_name' => $source[0], 'source_url' => $source[1], 'source_version' => $source[2], 'checked_on' => self::CHECKED_ON];
    }
}
