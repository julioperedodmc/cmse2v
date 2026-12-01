import fs from 'node:fs/promises';
import assert from 'node:assert/strict';
import {Workbook, SpreadsheetFile} from '@oai/artifact-tool';
const dir = '/Users/julio/Projects/cmse2v/outputs/transaccion-6351';
const data = JSON.parse(await fs.readFile(`${dir}/metricas-6351.json`, 'utf8'));
const wb = Workbook.create();
const overview = wb.worksheets.add('Por instante');
const raw = wb.worksheets.add('Lecturas originales');
const groups = new Map();
for (const row of data) {
  if (!groups.has(row.value_timestamp)) groups.set(row.value_timestamp, []);
  groups.get(row.value_timestamp).push(row);
}
const num = r => !r || r.value === '' || r.value === null ? null : Number(r.value);
const dates = s => new Date(s.replace(' ', 'T')+'Z');
const headers = ['Fecha UTC', 'Fecha Bolivia (UTC-4)', 'Contador energía (Wh)', 'Batería (%)', 'Temperatura cuerpo (°C)', 'Temperaturas salida (°C)', 'Voltaje (V)', 'Potencia importada (W)', 'Corriente exportada (A)', 'Corriente ofrecida (A)', 'Potencia exportada (W)'];
const rows = [...groups].map(([ts, values]) => {
  const find = (m, l) => num(values.find(r => r.measurand === m && (!l || r.location === l)));
  const t = dates(ts);
  return [t, new Date(t.getTime()-4*3600000), find('Energy.Active.Import.Register'),find('SoC'),find('Temperature','Body'),values.filter(r=>r.measurand==='Temperature' && r.location==='Outlet').map(r=>r.value).join(' / '),find('Voltage'),find('Power.Active.Import'),find('Current.Export'),find('Current.Offered'),find('Power.Active.Export')];
});
overview.getRange('A1').values = [['Transacción 6351 · EPSCBLP56 · conector 2']];
overview.getRange('A2').values = [['Fuente: SteVe de producción, exportación de la transacción 6351.']];
overview.getRange('A3').values = [['Celdas vacías = sin lectura. Las dos temperaturas de salida no tienen identificador de sensor.']];
overview.getRange(`A5:K${rows.length+5}`).values = [headers, ...rows];
const table = overview.tables.add(`A5:K${rows.length+5}`,true,'MetricasPorInstante');
table.showFilterButton = true;
overview.getRange(`A6:B${rows.length+5}`).setNumberFormat('yyyy-mm-dd hh:mm:ss.000');
overview.getRange(`C6:K${rows.length+5}`).setNumberFormat('0.###');
const keys = Object.keys(data[0]);
const rawHeaders = keys.map(k=>k==='value_timestamp' ? 'value_timestamp (UTC, original)' : k);
raw.getRange('A1').values = [['Lecturas originales: 6370 filas. Fechas UTC con precisión original.']];
raw.getRange('A2').values = [['Fuente: SteVe, connector_meter_value, transaction_pk=6351. Se conservan duplicados y valores vacíos.']];
const rawRows = data.map(r => keys.map(k => k==='value' ? num(r) : r[k]));
raw.getRangeByIndexes(3,0,rawRows.length+1,keys.length).values=[rawHeaders,...rawRows];
raw.tables.add(`A4:J${rawRows.length+4}`,true,'Lecturas6351').showFilterButton=true;
for (const sheet of [overview,raw]) {
  sheet.showGridLines = false;
  sheet.getUsedRange().format.font={name:'Arial',size:10,color:'#1E293B'};
  sheet.getUsedRange().format.rowHeight=22;
  sheet.getUsedRange().format.verticalAlignment='center';
  sheet.getUsedRange().format.columnWidth=24;
  sheet.getRange('A1').format.font={name:'Arial',size:14,bold:true,color:'#172554'};
}
overview.getRange('A5:K5').format={fill:'#1E3A5F',font:{name:'Arial',bold:true,color:'#FFFFFF'},wrapText:true,rowHeight:42};
overview.getRange('A5:B642').format.columnWidth=28;
overview.getRange('C5:K642').format.columnWidth=25;
overview.freezePanes.freezeRows(5);
raw.getRange('A4:J4').format={fill:'#1E3A5F',font:{name:'Arial',bold:true,color:'#FFFFFF'},wrapText:true,rowHeight:42};
raw.getRange('C4:C6374').format.columnWidth=34;
raw.getRange('G4:G6374').format.columnWidth=39;
raw.getRange('D5:D6374').setNumberFormat('0.###');
raw.freezePanes.freezeRows(4);
assert.equal(data.length,6370); assert.equal(rows.length,637);
assert.equal(rawRows.filter(r=>r[keys.indexOf('value')]===null).length,1911);
assert.equal(rows[0][3],7);assert.equal(rows.at(-1)[3],80);
assert.deepEqual(raw.getRange('A5:J5').values[0],rawRows[0]);
assert.deepEqual(raw.getRange('A6374:J6374').values[0],rawRows.at(-1));
wb.recalculate();
console.log((await wb.inspect({kind:'table',range:'Por instante!A5:K8',tableMaxRows:4,tableMaxCols:11,maxChars:2500})).ndjson);
for(const [sheet,range,name] of [['Por instante','A1:K10','vista-tabla.png'],['Lecturas originales','A1:J9','vista-originales.png']]) {
 const image=await wb.render({sheetName:sheet,range,scale:1,format:'png'});
 await fs.writeFile(`${dir}/${name}`,new Uint8Array(await image.arrayBuffer()));
}
await (await SpreadsheetFile.exportXlsx(wb)).save(`${dir}/tabla-metricas-6351.xlsx`);
console.log('Exportadas 637 muestras y 6370 lecturas; 1911 valores vacíos preservados.');
