// Commonly cited forms of the README's indices. MetalIndex keeps formulas configurable and versioned.
export const FORMULAS = [
  {
    abbr: 'CF',
    name: 'Contamination Factor',
    formula: <>CF<sub>i</sub> = C<sub>i</sub> / B<sub>i</sub></>,
    terms: 'C = measured concentration, B = background value',
    ref: 'Håkanson (1980)',
  },
  {
    abbr: 'DC',
    name: 'Degree of Contamination',
    formula: <>DC = Σ CF<sub>i</sub></>,
    terms: 'Sum of contamination factors of all metals',
    ref: 'Håkanson (1980)',
  },
  {
    abbr: 'PLI',
    name: 'Pollution Load Index',
    formula: <>PLI = (CF<sub>1</sub> × CF<sub>2</sub> × … × CF<sub>n</sub>)<sup>1/n</sup></>,
    terms: 'n = number of metals',
    ref: 'Tomlinson et al. (1980)',
  },
  {
    abbr: 'Igeo',
    name: 'Geo-accumulation Index',
    formula: <>I<sub>geo</sub> = log<sub>2</sub>(C<sub>n</sub> / 1.5 B<sub>n</sub>)</>,
    terms: '1.5 corrects for natural background variation',
    ref: 'Müller (1969)',
  },
  {
    abbr: 'EF',
    name: 'Enrichment Factor',
    formula: <>EF = (C<sub>x</sub>/C<sub>ref</sub>)<sub>sample</sub> / (C<sub>x</sub>/C<sub>ref</sub>)<sub>bg</sub></>,
    terms: 'ref = conservative reference element (e.g. Al, Fe)',
    ref: 'Buat-Ménard & Chesselet (1979)',
  },
  {
    abbr: 'HPI',
    name: 'Heavy Metal Pollution Index',
    formula: <>HPI = Σ W<sub>i</sub>Q<sub>i</sub> / Σ W<sub>i</sub></>,
    terms: 'W = unit weight, Q = sub-index of each metal',
    ref: 'Mohan et al. (1996)',
  },
  {
    abbr: 'HEI',
    name: 'Heavy Metal Evaluation Index',
    formula: <>HEI = Σ H<sub>c</sub> / H<sub>mac</sub></>,
    terms: 'H_c = measured, H_mac = maximum admissible concentration',
    ref: 'Edet & Offiong (2002)',
  },
  {
    abbr: 'NPI',
    name: 'Nemerow Pollution Index',
    formula: <>P<sub>N</sub> = √[(P<sub>avg</sub><sup>2</sup> + P<sub>max</sub><sup>2</sup>) / 2]</>,
    terms: 'P = single-factor index (C_i / S_i)',
    ref: 'Nemerow (1974)',
  },
]
