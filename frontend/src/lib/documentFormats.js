/**
 * The built-in wording and options of the printed documents, and what the administrator may change.
 * The administrator's changes are stored on the server (meta.document_formats) and sit on top of these defaults.
 * Keep the field names in step with DocumentFormat::FIELDS in the backend (app/Models/DocumentFormat.php).
 *
 * Field types: text (one line), long (a paragraph), bool (shown or hidden), rows (a number from 1 to 6).
 * In text fields a new line is printed as a line break. In the health certificate law a {blank} prints an empty line to write on.
 */

export const DOC_DEFAULTS = {
  permit: {
    title: 'SANITARY PERMIT',
    issued_to: 'ISSUED TO:',
    registered_caption: '(REGISTERED NAME)',
    nature_caption: '(NATURE OF BUSINESS)',
    address_label: 'ADDRESS:',
    permit_no_label: 'SANITARY PERMIT No.',
    issued_label: 'DATE ISSUED:',
    expires_label: 'DATE OF EXPIRATION:',
    law: 'This permit is not transferable and will be revoked for violation of Sanitary Rules, Laws or Regulations and P.D 522 & 856 and Local Ordinance.',
    recommend_label: 'Recommending Approval:',
    approved_label: 'Approved:',
    show_payment: true,
    or_no_label: 'Or No.:',
    or_amount_label: 'Amount Paid:',
    or_date_label: 'Date Paid:',
    banner: 'This permit must be posted in a conspicuous place for public view',
    footer: 'VAMOS SAN CARLOS',
  },
  health_card_front: {
    republic_line: 'REPUBLIC OF THE PHILIPPINES',
    seal_caption: 'CITY\nSEAL',
    smoking_caption: 'NO\nSMOKING',
    show_form_no: true,
    form_no: 'EHS Form No. 102-A',
    title: 'HEALTH\nCERTIFICATE',
    reg_label: 'Reg. No.',
    photo_text: '1×1\nID Photo',
    law: 'Pursuant to the provisions of P.D. 522, P.D. 856 and City Ordinance No. {blank} s. {blank}, this certificate is issued to:',
    name_label: 'Name',
    occupation_label: 'Occupation',
    age_label: 'Age',
    sex_label: 'Sex',
    nationality_label: 'Nationality',
    work_label: 'Place of work',
    patient_sig: 'Signature of the Patient',
    inspector_label: 'Sanitary Inspector',
    head_label: 'City Government Department Head /\nCity Health Officer',
    show_dates: true,
    issued_label: 'DATE OF ISSUANCE',
    expires_label: 'DATE OF EXPIRATION',
  },
  health_card_back: {
    title: 'IMPORTANT',
    notice: 'This Health Certificate is non-transferable. Always wear your Certificate in the upper Left side front portion of your garment while working. Valid only until the next date of Examination, as indicated below:',
    col_date: 'DATE',
    col_kind: 'KIND',
    col_result: 'DATE OF RESULT',
    rows: 3,
    show_t1: true,
    t1: 'IMMUNIZATION',
    show_t2: true,
    t2: 'X-RAY FLUOROSCOPIC EXAM',
    show_t3: true,
    t3: 'STOOL & OTHER EXAM. Required',
  },
};

// The office header (printed on every document) takes its built-in wording from the server: meta.office_defaults.
export const OFFICE_FIELDS = [
  ['republic', 'Country line', 'text'], ['province', 'Province line', 'text'], ['city', 'City line', 'text'], ['city_short', 'City, short (health certificate)', 'text'],
  ['name', 'Office name', 'text'], ['facility', 'Facility (sanitary permit)', 'text'], ['health_facility', 'Facility (health certificate)', 'text'], ['region', 'Region line', 'text'],
];

/** What the editor shows for each document: [heading, [[field, label, type], ...]] groups. */
export const DOC_EDITOR = {
  permit: [
    ['Title and captions', [['title', 'Title', 'text'], ['issued_to', 'Issued to label', 'text'], ['registered_caption', 'Caption under the name', 'text'], ['nature_caption', 'Caption under the nature of business', 'text'], ['address_label', 'Address label', 'text']]],
    ['Permit details', [['permit_no_label', 'Permit number label', 'text'], ['issued_label', 'Date issued label', 'text'], ['expires_label', 'Date of expiration label', 'text'], ['law', 'Legal notice', 'long']]],
    ['Signatures and payment', [['recommend_label', 'Recommending label', 'text'], ['approved_label', 'Approved label', 'text'], ['show_payment', 'Show the payment line (OR number, amount, date)', 'bool'], ['or_no_label', 'OR number label', 'text'], ['or_amount_label', 'Amount label', 'text'], ['or_date_label', 'Date paid label', 'text']]],
    ['Bottom of the page', [['banner', 'Banner', 'long'], ['footer', 'Footer line', 'text']]],
  ],
  health_card_front: [
    ['Header', [['republic_line', 'Country line', 'text'], ['seal_caption', 'Caption of the left logo', 'text'], ['smoking_caption', 'Caption of the right logo', 'text']]],
    ['Title', [['show_form_no', 'Show the form number', 'bool'], ['form_no', 'Form number', 'text'], ['title', 'Title', 'text'], ['reg_label', 'Registration number label', 'text'], ['photo_text', 'Text inside the empty photo box', 'text']]],
    ['Legal notice', [['law', 'Notice above the name ({blank} prints a line to write on)', 'long']]],
    ['Person details', [['name_label', 'Name label', 'text'], ['occupation_label', 'Occupation label', 'text'], ['age_label', 'Age label', 'text'], ['sex_label', 'Sex label', 'text'], ['nationality_label', 'Nationality label', 'text'], ['work_label', 'Place of work label', 'text']]],
    ['Signatures', [['patient_sig', 'Patient signature label', 'text'], ['inspector_label', 'Inspector label', 'text'], ['head_label', 'Department head label', 'text']]],
    ['Dates at the bottom', [['show_dates', 'Show the dates of issuance and expiration', 'bool'], ['issued_label', 'Issuance label', 'text'], ['expires_label', 'Expiration label', 'text']]],
  ],
  health_card_back: [
    ['Notice', [['title', 'Title', 'text'], ['notice', 'Notice', 'long']]],
    ['Tables', [['col_date', 'First column', 'text'], ['col_kind', 'Second column', 'text'], ['col_result', 'Third column', 'text'], ['rows', 'Blank rows in each table (1 to 6)', 'rows']]],
    ['Table 1', [['show_t1', 'Show this table', 'bool'], ['t1', 'Heading', 'text']]],
    ['Table 2', [['show_t2', 'Show this table', 'bool'], ['t2', 'Heading', 'text']]],
    ['Table 3', [['show_t3', 'Show this table', 'bool'], ['t3', 'Heading', 'text']]],
  ],
};

export const DOC_TABS = [
  ['office', 'Office header'],
  ['permit', 'Sanitary permit'],
  ['health_card_front', 'Health certificate, front'],
  ['health_card_back', 'Health certificate, back'],
];
