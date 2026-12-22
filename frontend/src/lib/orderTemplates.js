// The City Health Office's printed sanitary orders. Each form has its own standard wording, copied from the
// signed orders: Sari-sari store, Piggery / Poultry and Water refilling station. Anything else uses "general".

export const ORDER_TYPES = [
  { value: 'general', label: 'General sanitary order' },
  { value: 'sari_sari', label: 'Sari-sari store' },
  { value: 'piggery_poultry', label: 'Piggery / Poultry' },
  { value: 'water_refilling', label: 'Water refilling station' },
];

export const ORDER_TEMPLATES = {
  sari_sari: {
    violations: [
      'Per PD # 856 Chapter III Section 5: Special Provisions',
      'a. Groceries and Sari-Sari Stores',
      '    1. Sari-Sari Stores - you are operating a Sari-Sari Store for public patronage without Sanitary Permit and Health Certificates which are violations to the Sanitation Code of the Philippines.',
      '    2. Application or renewal of Sanitary Permit-',
      '        2.5 The permit shall be valid for one year, ending on the last day of December of each year, and shall be renewed every year.',
      '        2.6 The Sanitary Permit shall be posted in a conspicuous place of the establishment and shall be available for inspection by health and other regulatory personnel.',
    ].join('\n'),
    order: [
      'Your violation/s are enumerated in this Sanitary Order and you are given 15 days to comply and secure a Sanitary Permit at the City Health Office.',
      'Failure of compliance will be subject to legal actions.',
      '',
      'Recommendations for Compliance:',
      '1. Secure/renew a Sanitary Permit for your business.',
      '2. Secure health certificate/s for your employee/s.',
      '',
      'Our office is open and you can visit us anytime convenient for you. We are willing to help/give you advice and guidance regarding this matter.',
    ].join('\n'),
  },

  piggery_poultry: {
    violations: [
      '1. Violation of Ordinance No. 24-03   An ordinance Regulating The operation of Commercial and Backyard Piggery, Poultry, Game fowl, and other livestock animal farm in the City of San Carlos.',
      '',
      'Article VIII Section I Standards and Requirements.',
      '',
      '1. Piggery, poultry, gamefowl and other livestock animal farms shall not be located within a 25-meter radius of sources of ground, surface drinking water and other bodies of water.',
      '2. Medium and large commercial piggery, poultry, gamefowl, and livestock animal farms shall be at least 100 meters away from the built-up areas (residential, commercial, institutional, and industrial) as designated in the city\'s Comprehensive Land Use Plan.',
      '3. The establishment of commercial farming shall be in accordance with the zoning classification of the city.',
      '4. A contract growing on a commercial piggery, poultry, gamefowl, and livestock animal farm shall be 1 kilometer away from the national highway and major roads.',
      '5. No Business and Sanitary Permit.',
    ].join('\n'),
    order: [
      '1. You are ordered to transfer or relocate your piggery immediately within 15 days upon receipt of this order.',
      '2. Continuous violation with this Sanitary Order, our office will take action and implement Article X (Penal Clause) Section I - A penalty amounting to two thousand pesos (Php 2,000.00) and temporary closure shall be imposed on all violator\'s for the first offense, Three thousand pesos (Php3,000.00) and the temporary closure of the animal farm for the second offense, and five thousand pesos (Php5,000.00 pesos) and the permanent closure of the animal farm for the third offense.',
      '3. For queries and/or clarification please feel free to visit San Carlos City Health Office.',
    ].join('\n'),
  },

  water_refilling: {
    violations: [
      'A water collection sample was done by the Sanitation Inspector at your establishment and the following are noted, as follows:',
      '1. There is a presence of total coliforms on the water sample',
      '2. Despite 4 times collection done on your water refilling station, the same result came up.',
    ].join('\n'),
    order: [
      'Based on the violations noted, a SANITARY ORDER is issued to you stipulating a TEMPORARY CLOSURE of your establishment for VIOLATING the Philippine National Standard for Drinking Water.',
      '',
      'Recommendations for Compliance:',
      '1. You have to comply with the MONTHLY Bacteriological Water Analysis Test by a DOH Accredited Laboratory Clinic in order to pass the PNSDW.',
      '2. Complete rehabilitation of your machine',
      '3. Thorough checking if the membrane, filter and ultra violet are functioning well and if necessary change the filter and membrane.',
      '4. RESUME OF OPERATION can only be done upon COMPLIANCE.',
    ].join('\n'),
  },
};

/** Picks the form from what the business does, so the right one is ready when the establishment is chosen. */
export function guessOrderType(est) {
  const n = `${est?.nature_of_business || ''} ${est?.business_name || ''}`.toLowerCase();
  if (/sari[\s-]?sari/.test(n)) return 'sari_sari';
  if (/piggery|poultry|swine|hog|gamefowl|livestock/.test(n)) return 'piggery_poultry';
  if (/water\s*refill/.test(n)) return 'water_refilling';
  return 'general';
}
