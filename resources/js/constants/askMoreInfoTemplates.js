export const ASK_MORE_INFO_TEMPLATES = [
  {
    id: 'blotter_form',
    label: 'Blotter info form',
    formType: 'blotter',
    body: {
      en: [
        'Good day{{reporter_name}}! Thank you for reporting this concern ({{concern_code}}).',
        'To have your report officially recorded in the Barangay Blotter, please fill out this short form: {{form_link}}',
        'Some details are already filled in. Please complete the rest and submit. Note that a blotter entry only records that an incident was reported and is not a formal complaint. The link expires in 7 days.',
        '— Barangay Calarian',
      ].join('\n\n'),
    },
  },
  {
    id: 'complaint_form',
    label: 'Complaint info form',
    formType: 'complaint',
    body: {
      en: [
        'Good day{{reporter_name}}! Thank you for reaching out to Barangay Calarian regarding {{concern_code}}.',
        'To file a formal complaint under Katarungang Pambarangay, please fill out this short form: {{form_link}}',
        'Some details are already filled in. Please complete the rest and submit. Our staff will assess jurisdiction, residency, and eligibility before docketing your complaint. The link expires in 7 days.',
        '— Barangay Calarian',
      ].join('\n\n'),
    },
  },
  {
    id: 'blotter',
    label: 'Plain text: Blotter',
    formType: null,
    body: {
      en: [
        'Good day{{reporter_name}}! Thank you for reporting this concern ({{concern_code}}).',
        '',
        'If you would like to record your report in the official Barangay Blotter, please provide the following information:',
        '',
        '1. Your full name, contact number, and address',
        '2. Date and approximate time of the incident',
        '3. Exact location or landmark, and the Purok',
        '4. Name or description of any person involved (if known), with their address or other identifying details',
        '5. A detailed, factual account of what happened',
        '6. Any supporting photos or documents (optional)',
        '',
        'Please note that a blotter entry only records that an incident was reported. It is not a formal complaint.',
        '',
        'Thank you.',
        '— Barangay Calarian',
      ].join('\n'),
    },
  },
  {
    id: 'complaint',
    label: 'Plain text: Complaint',
    formType: null,
    body: {
      en: [
        'Good day{{reporter_name}}! Thank you for reaching out to the Barangay regarding {{concern_code}}.',
        '',
        'If you would like to file a formal complaint (Katarungang Pambarangay), please provide the following information:',
        '',
        'Complainant (you):',
        '1. Full legal name (and alias, if any)',
        '2. Contact number',
        '3. Complete residential address',
        '4. Residency status (Calarian resident or non-resident)',
        '',
        'Respondent (the person you are complaining about):',
        '5. Full legal name (and alias, if any)',
        '6. Contact number (if known)',
        '7. Residential address or where notices can be served',
        '',
        'Details of the dispute:',
        '8. What happened, in chronological order',
        '9. When and where it happened (including Purok)',
        '10. The rights violated or injury you are claiming',
        '11. The relief or remedy you are requesting',
        '',
        'Once received, our staff will assess jurisdiction, residency, and KP eligibility before endorsing your complaint for docketing as an official Barangay Case.',
        '',
        'Thank you.',
        '— Barangay Calarian',
      ].join('\n'),
    },
  },
];

export function formatAskMoreInfoTemplate(
  template,
  { reporterName = '', concernCode = '', formLink = '' } = {},
  lang = 'en',
) {
  const rawBody = typeof template?.body === 'string'
    ? template.body
    : (template?.body?.[lang] ?? template?.body?.en ?? '');

  const trimmedName = String(reporterName ?? '').trim();
  const trimmedCode = String(concernCode ?? '').trim();
  const trimmedLink = String(formLink ?? '').trim();

  const formattedName = trimmedName !== '' ? `, ${trimmedName}` : '';
  const formattedCode = trimmedCode !== '' ? trimmedCode : 'your concern';

  return rawBody
    .replaceAll('{{reporter_name}}', formattedName)
    .replaceAll('{{concern_code}}', formattedCode)
    .replaceAll('{{form_link}}', trimmedLink)
    .replace(/\{\{[^}]+\}\}/g, '');
}

export default ASK_MORE_INFO_TEMPLATES;
