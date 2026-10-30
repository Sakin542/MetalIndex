// DEMO DATA — values taken from the dashboard design mockup so the layout can be previewed.
// They are not real measurements. Replace this module with calls to the Laravel API
// (VITE_API_URL) once it is available; the dashboard reads everything from here.

export const STATS = [
  { label: 'Total Projects', value: 12, delta: 2, icon: 'folder', tone: 'green' },
  { label: 'Total Samples', value: 248, delta: 36, icon: 'drop', tone: 'blue' },
  { label: 'Lab Results', value: 236, delta: 28, icon: 'flask', tone: 'purple' },
  { label: 'Active Analysis', value: 7, delta: 2, icon: 'chart', tone: 'orange' },
]

// mg/L by medium
export const CONCENTRATIONS = [
  { metal: 'Pb', water: 0.04, soil: 0.062, sediment: 0.05 },
  { metal: 'Cd', water: 0.09, soil: 0.165, sediment: 0.118 },
  { metal: 'As', water: 0.03, soil: 0.068, sediment: 0.056 },
  { metal: 'Cr', water: 0.024, soil: 0.012, sediment: 0.02 },
  { metal: 'Hg', water: 0.03, soil: 0.04, sediment: 0.06 },
]

export const INDICES = [
  { code: 'HPI', value: 2.34, level: 'Low' },
  { code: 'HEI', value: 1.87, level: 'Low' },
  { code: 'CF', value: 3.12, level: 'Moderate' },
  { code: 'PLI', value: 1.56, level: 'Low' },
  { code: 'EF', value: 2.08, level: 'Moderate' },
  { code: 'Igeo', value: 1.22, level: 'Low' },
]

export const PROJECTS = [
  { name: 'Dhaka River Heavy Metal Study', location: 'Dhaka, Bangladesh', status: 'In Progress', samples: 48 },
  { name: 'Soil Contamination Assessment', location: 'Rangpur', status: 'Completed', samples: 36 },
  { name: 'Groundwater Quality Analysis', location: 'Chittagong', status: 'In Progress', samples: 62 },
  { name: 'Coastal Sediment Study', location: "Cox's Bazar", status: 'Planning', samples: 0 },
  { name: 'Industrial Area Monitoring', location: 'Gazipur', status: 'Completed', samples: 40 },
]

// Average concentration trend, mg/L
export const TREND = {
  months: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
  series: [
    { key: 'Pb', color: '#1a68c0', values: [0.123, 0.11, 0.115, 0.132, 0.128, 0.134] },
    { key: 'Cd', color: '#f2702f', values: [0.075, 0.07, 0.074, 0.087, 0.081, 0.082] },
    { key: 'As', color: '#5fb84a', values: [0.033, 0.033, 0.036, 0.047, 0.038, 0.041] },
  ],
}

export const INSIGHTS = {
  headline: 'The system detected 3 potential anomalies in Site 04 (Pb, Cr, Hg).',
  items: [
    { icon: 'trend', text: 'Increasing trend in Pb concentration (last 3 months)' },
    { icon: 'link', text: 'High correlation between Cr and Ni (r = 0.82)' },
    { icon: 'pin', text: 'Potential hotspot near Industrial Zone' },
  ],
}

export const NOTIFICATIONS = 3
