/**
 * @OnlyCurrentDoc
 * Leads da LP Top Green. Projeto vinculado ao CRM 2026 da Top Green.
 */

const TOPGREEN_SHEET = 'Leads LP Top Green';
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
      // O CRM já tem linhas numeradas e formatadas. getLastRow() inclui essas
      // linhas vazias; appendRow() colocaria o lead depois de todas elas.
      const existingRows = lastRow > 2
        ? sheet.getRange(3, 2, lastRow - 2, 12).getValues() : [];
      const emptyIndex = existingRows.findIndex(row => row.every(value => value === '' || value === null));
      const targetRow = emptyIndex < 0 ? lastRow + 1 : emptyIndex + 3;
      if (targetRow > sheet.getMaxRows()) sheet.insertRowAfter(sheet.getMaxRows());
      if (targetRow > lastRow && lastRow >= 3) {
        const source = sheet.getRange(lastRow, 1, 1, 13);
        const target = sheet.getRange(targetRow, 1, 1, 13);
        source.copyTo(target, SpreadsheetApp.CopyPasteType.PASTE_FORMAT, false);
        source.copyTo(target, SpreadsheetApp.CopyPasteType.PASTE_DATA_VALIDATION, false);
      }
      if (!sheet.getRange(targetRow, 1).getValue()) {
        const previousNumber = Number(sheet.getRange(targetRow - 1, 1).getValue());
        sheet.getRange(targetRow, 1).setValue(Number.isFinite(previousNumber) && previousNumber > 0
          ? previousNumber + 1 : targetRow);
      }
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
      sheet.getRange(targetRow, 2, 1, 4).setValues([[
        topgreenText_(lead.nome, 120),
        topgreenText_('+55' + phone, 20),
        'LP Top Green (site)',
        isNaN(receivedAt.getTime()) ? new Date() : receivedAt,
      ]]);
      sheet.getRange(targetRow, 13).setValue(notes);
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
