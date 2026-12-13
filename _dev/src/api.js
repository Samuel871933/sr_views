const root = document.getElementById('sr-views-app');
export const config = JSON.parse(root.dataset.config);

export async function api(action, body) {
  const r = await fetch(config.ajaxUrl + '&ajax=1&action=' + action, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(body),
  });
  let j;
  try {
    j = await r.json();
  } catch {
    throw new Error(t('Invalid server response (session expired?)'));
  }
  if (!j.ok) throw new Error(j.error || t('Error'));
  return j;
}

// UI strings come translated from PrestaShop (SrViewsI18n); {name} placeholders are filled here.
export const t = (s, vars = {}) => Object.entries(vars).reduce((r, [k, v]) => r.split('{' + k + '}').join(v), config.i18n?.[s] ?? s);

export function exportUrl(payload) {
  return config.ajaxUrl + '&ajax=1&action=export&payload=' + encodeURIComponent(JSON.stringify(payload));
}
