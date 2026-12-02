/**
 * @OnlyCurrentDoc
 * Leads da LP Top Green. Projeto vinculado ao CRM 2026 da Top Green.
 */

const TOPGREEN_SHEET = '2026';
const TOPGREEN_TOKEN_PROPERTY = 'TOPGREEN_WEBHOOK_TOKEN';

function topgreenJson_(value) {
  return ContentService.createTextOutput(JSON.stringify(value))
    .setMimeType(ContentService.MimeType.JSON);
}

function topgreenText_(value, maxLength) {
  const text = String(value || '').trim().slice(0, maxLength).replace(/[\x00-\x1f\x7f]/g, ' ');
  // Impede que conteúdo enviado pelo formulário seja avaliado como fórmula.
  return /^[=+\-@]/.test(text) ? "'" + text : text;
}

function doPost(e) {
  try {
    if (!e || !e.postData || !e.postData.contents || e.postData.contents.length > 8192) {
      return topgreenJson_({ ok: false });
    }
    const request = JSON.parse(e.postData.contents);
    const expectedToken = PropertiesService.getScriptProperties().getProperty(TOPGREEN_TOKEN_PROPERTY);
    if (!expectedToken || request.token !== expectedToken || !request.lead) {
      return topgreenJson_({ ok: false });
    }

    const lead = request.lead;
    const id = String(lead.id || '');
    const phone = String(lead.whats || '').replace(/\D/g, '');
    if (!/^[a-f0-9-]{36}$/.test(id) || !/^\d{10,11}$/.test(phone) ||
        !String(lead.nome || '').trim() || !String(lead.marca || '').trim() ||
        !String(lead.modelo || '').trim() || !/^\d{4}$/.test(String(lead.ano || ''))) {
      return topgreenJson_({ ok: false });
    }

    const lock = LockService.getScriptLock();
    lock.waitLock(10000);
    try {
      const book = SpreadsheetApp.getActiveSpreadsheet();
      const sheet = book && book.getSheetByName(TOPGREEN_SHEET);
      if (!sheet) return topgreenJson_({ ok: false });

      const lastRow = sheet.getLastRow();
      if (lastRow > 2 && sheet.getRange(3, 13, lastRow - 2, 1)
        .createTextFinder('ID do lead: ' + id).matchCase(true).findNext()) {
        return topgreenJson_({ ok: true, id: id, duplicate: true });
      }

      const receivedAt = new Date(String(lead.received_at || ''));
      const previousNumber = Number(sheet.getRange(lastRow, 1).getValue());
      const nextNumber = Number.isFinite(previousNumber) && previousNumber > 0
        ? previousNumber + 1 : lastRow + 1;
      const notes = [
        'ID do lead: ' + id,
        'Moto: ' + [lead.marca, lead.modelo, lead.ano].map(v => topgreenText_(v, 80)).join(' '),
        'Recebido: ' + Utilities.formatDate(isNaN(receivedAt.getTime()) ? new Date() : receivedAt,
          Session.getScriptTimeZone(), 'dd/MM/yyyy, HH:mm:ss'),
        'UTM source: ' + topgreenText_(lead.utm_source, 150),
        'UTM medium: ' + topgreenText_(lead.utm_medium, 150),
        'UTM campaign: ' + topgreenText_(lead.utm_campaign, 150),
        'UTM content: ' + topgreenText_(lead.utm_content, 150),
      ].join('\n');
      sheet.appendRow([
        nextNumber,
        topgreenText_(lead.nome, 120),
        topgreenText_('+55' + phone, 20),
        'LP Top Green (site)',
        isNaN(receivedAt.getTime()) ? new Date() : receivedAt,
        '', '', '', '', '', '', '',
        notes,
      ]);
      if (lastRow >= 3) {
        sheet.getRange(lastRow, 1, 1, 13).copyTo(
          sheet.getRange(lastRow + 1, 1, 1, 13), SpreadsheetApp.CopyPasteType.PASTE_FORMAT, false);
      }
      SpreadsheetApp.flush();
      return topgreenJson_({ ok: true, id: id, duplicate: false });
    } finally {
      lock.releaseLock();
    }
  } catch (error) {
    // Não devolve nem registra dados do lead ou credenciais em erros públicos.
    return topgreenJson_({ ok: false });
  }
}

function authorizeTopgreenSheet() {
  const book = SpreadsheetApp.getActiveSpreadsheet();
  const sheet = book && book.getSheetByName(TOPGREEN_SHEET);
  if (!sheet || sheet.getRange('B2').getValue().trim() !== 'Nome') {
    throw new Error('A guia 2026 do CRM não está pronta.');
  }
  return sheet.getName();
}
