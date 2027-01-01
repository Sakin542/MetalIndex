<?php

namespace App\Support\Laboratory;

/**
 * Published methods, each read in the PDF of the U.S. EPA that its link opens. The lists of
 * metals are those of the documents. Ranges and detection limits of a document are not here:
 * they are not those of any laboratory.
 */
final class StandardMethods
{
    public const CHECKED_ON = '2027-01-01';

    private const WATER = 'https://www.epa.gov/sites/default/files/2015-08/documents/';

    private const SW846 = 'https://www.epa.gov/sites/default/files/2015-12/documents/';

    private const DIGESTED = 'Soil and sediment only after digestion.';

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $waters = ['groundwater', 'surface_water'];
        $solids = ['soil', 'sediment'];
        $both = ['dissolved', 'total'];
        $flame = 'Only with the digestion for FLAA or ICP-AES';
        $furnace = 'Only with the digestion for GFAA or ICP-MS';
        $either = 'With either digestion; the two cannot be exchanged';

        return [
            self::method('EPA 200.7', 'Determination of Metals and Trace Elements in Water and Wastes by Inductively Coupled Plasma-Atomic Emission Spectrometry', '4.4', '1994', 'ICP-AES', [...$waters, ...$solids], $both,
                'Al Sb As Ba Be B Cd Ca Ce Cr Co Cu Fe Pb Li Mg Mn Hg Mo Ni P K Se SiO2 Ag Na Sr Tl Sn Ti V Zn', ['Pb', 'Cd', 'Cr', 'As', 'Hg', 'Ni', 'Cu', 'Zn', 'Fe', 'Mn', 'Co', 'Mo'], self::WATER.'method_200-7_rev_4-4_1994.pdf', self::DIGESTED.' Total recoverable elements.'),
            self::method('EPA 200.8', 'Determination of Trace Elements in Waters and Wastes by Inductively Coupled Plasma - Mass Spectrometry', '5.4', '1994', 'ICP-MS', [...$waters, ...$solids], $both,
                'Al Sb As Ba Be Cd Cr Co Cu Pb Mn Hg Mo Ni Se Ag Tl Th U V Zn', ['Pb', 'Cd', 'Cr', 'As', 'Hg', 'Ni', 'Cu', 'Zn', 'Mn', 'Co', 'Mo'], self::WATER.'method_200-8_rev_5-4_1994.pdf', self::DIGESTED.' Total recoverable elements.'),
            self::method('EPA 200.9', 'Determination of Trace Elements by Stabilized Temperature Graphite Furnace Atomic Absorption', '2.2', '1994', 'Graphite furnace AAS', [...$waters, ...$solids], $both,
                'Al Sb As Be Cd Cr Co Cu Fe Pb Mn Ni Se Ag Tl Sn', ['Pb', 'Cd', 'Cr', 'As', 'Ni', 'Cu', 'Fe', 'Mn', 'Co'], self::WATER.'method_200-9_rev_2-2_1994.pdf', self::DIGESTED.' Total recoverable elements.'),
            self::method('EPA 245.1', 'Determination of Mercury in Water by Cold Vapor Atomic Absorption Spectrometry', '3.0', '1994', 'Cold vapour AAS', $waters, ['total'], 'Hg', ['Hg'], self::WATER.'method_245-1_rev_3_1994.pdf', 'Drinking, surface, ground, sea and brackish water and wastewater.'),
            self::method('EPA 1631', 'Mercury in Water by Oxidation, Purge and Trap, and Cold Vapor Atomic Fluorescence Spectrometry', 'E', 'August 2002', 'Cold vapour AFS', $waters, $both, 'Hg', ['Hg'], self::WATER.'method_1631e_2002.pdf', 'Water, filtered or unfiltered. EPA-821-R-02-019.'),
            self::method('EPA 218.6', 'Determination of Dissolved Hexavalent Chromium in Drinking Water, Groundwater, and Industrial Wastewater Effluents by Ion Chromatography', '3.3', 'May 1994', 'Ion chromatography', ['groundwater'], ['dissolved'], 'Chromium VI', ['CrVI'], self::WATER.'method_218-6_rev_3-3_1994.pdf',
                'Drinking water, groundwater and industrial wastewater effluents. The document does not name surface water.'),
            self::method('EPA 3050B', 'Acid Digestion of Sediments, Sludges, and Soils', '2', 'December 1996', 'Acid digestion', $solids, ['total'], 'For FLAA or ICP-AES: Al Sb Ba Be Cd Ca Cr Co Cu Fe Pb Mg Mn Mo Ni K Ag Na Tl V Zn. For GFAA or ICP-MS: As Be Cd Cr Co Fe Pb Mo Se Tl.',
                ['Pb' => $either, 'Cd' => $either, 'Cr' => $either, 'As' => $furnace, 'Ni' => $flame, 'Cu' => $flame, 'Zn' => $flame, 'Fe' => $either, 'Mn' => $flame, 'Co' => $either, 'Mo' => $either], self::SW846.'3050b.pdf',
                'Two digestions that cannot be exchanged for each other. The document says that it is not a total digestion for most samples.', 'preparation'),
            self::method('EPA 3060A', 'Alkaline Digestion for Hexavalent Chromium', '1', 'December 1996', 'Alkaline digestion', $solids, null, 'Chromium VI', ['CrVI'], self::SW846.'3060a.pdf', 'Soils, sludges, sediments and similar waste. The document names EPA 7196 and EPA 7199 to measure the digest.', 'preparation'),
            self::method('EPA 7196A', 'Chromium, Hexavalent (Colorimetric)', '1', 'July 1992', 'Colorimetry (UV-VIS)', ['groundwater', ...$solids], ['dissolved'], 'Chromium VI', ['CrVI'], self::SW846.'7196a.pdf',
                'Dissolved chromium VI in EP/TCLP extracts and groundwater; the document says that it may also be applicable to certain domestic and industrial wastes. It does not name surface water. Soil and sediment only after digestion with EPA 3060A, which names this method.'),
            self::method('EPA 7199', 'Determination of Hexavalent Chromium in Drinking Water, Groundwater and Industrial Wastewater Effluents by Ion Chromatography', '0', 'December 1996', 'Ion chromatography', ['groundwater', ...$solids], null, 'Chromium VI', ['CrVI'], self::SW846.'7199.pdf',
                'Drinking water, groundwater and industrial wastewater effluents. The document does not name surface water. Soil and sediment only after digestion with EPA 3060A, which names this method.'),
            self::method('EPA 6020B', 'Inductively Coupled Plasma-Mass Spectrometry', '2', 'July 2014', 'ICP-MS', [...$waters, ...$solids], $both, 'Al Sb As Ba Be Cd Ca Cr Co Cu Fe Pb Mg Mn Hg Ni K Se Ag Na Tl V Zn', ['Pb', 'Cd', 'Cr', 'As', 'Hg', 'Ni', 'Cu', 'Zn', 'Fe', 'Mn', 'Co'], self::SW846.'6020b.pdf',
                self::DIGESTED.' Total means acid-leachable. SW-846 Update V.'),
        ];
    }

    /** @param  list<string>  $types  @param  list<string>|null  $fractions  @param  array<int|string, string>  $metals  Symbols, or symbol => note  @return array<string, mixed> */
    private static function method(string $code, string $title, string $revision, string $published, string $technique, array $types, ?array $fractions, string $listed, array $metals, string $url, string $note, string $kind = 'measurement'): array
    {
        return [
            'method_code' => $code, 'metals' => array_is_list($metals) ? array_fill_keys($metals, null) : $metals,
            'values' => ['name' => $title, 'version' => $revision, 'published' => $published, 'publisher' => 'U.S. Environmental Protection Agency', 'kind' => $kind, 'technique' => $technique, 'applicable_sample_types' => $types, 'fractions' => $fractions, 'listed_analytes' => $listed, 'scope_note' => $note,
                'source_name' => "U.S. EPA, {$code}", 'source_url' => $url],
        ];
    }
}
