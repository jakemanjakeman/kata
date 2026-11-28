import assert from 'assert';
import {parseStatement, statementLines, statementMonthNotice} from '../app/statement-parser.mjs';

function line(text, page = 1) { return {text, page, cells:[{text, x:0, width:500}]}; }
const result = parseStatement([
    line('Statement balance $999.00'),
    line('11/02 11/03 GROCERY STORE 12.34'),
    line('Nov 4, 2026 CAFE 5.60'),
    line('2026-11-05 ONLINE PAYMENT -100.00'),
    line('11/06 REFUND 9.50 CR'),
    line('10/31 HOTEL 150.00'),
    line('11/31 INVALID DATE 20.00'),
    line('11/10 UNREADABLE AMOUNT'),
    line('11/12 MULTI COLUMN 25.00 475.00')
], '2026-11');
assert.strictEqual(result.rows.length, 6);
assert.strictEqual(result.rows[0].name, 'GROCERY STORE');
assert.strictEqual(result.rows[0].date, '2026-11-02');
assert.strictEqual(result.rows[0].amount, '12.34');
assert.strictEqual(result.rows[1].date, '2026-11-04');
assert.strictEqual(result.rows[2].type, 'income');
assert.strictEqual(result.rows[3].type, 'income');
assert(result.skipped.some(row => row.reason.includes('Outside audit month')));
assert.strictEqual(result.rows[4].date, '');
assert.strictEqual(result.skipped.length, 2);
assert(result.rows[5].notes.some(note => note.includes('Multiple amounts')));

const headers = {text:'Date Description Withdrawals Deposits Balance', page:1, cells:[{text:'Date',x:10,width:30},{text:'Description',x:80,width:70},{text:'Withdrawals',x:300,width:60},{text:'Deposits',x:400,width:60},{text:'Balance',x:500,width:60}]};
const debit = {text:'11/03 GROCERIES 45.00 955.00',page:1,cells:[{text:'11/03',x:10,width:30},{text:'GROCERIES',x:80,width:70},{text:'45.00',x:310,width:40},{text:'955.00',x:510,width:40}]};
const credit = {text:'11/04 PAYCHECK 1,000.00 1,955.00',page:1,cells:[{text:'11/04',x:10,width:30},{text:'PAYCHECK',x:80,width:70},{text:'1,000.00',x:400,width:60},{text:'1,955.00',x:500,width:60}]};
const table = parseStatement([headers,debit,credit], '2026-11', 'bank');
assert.strictEqual(table.rows[0].amount,'45.00');
assert.strictEqual(table.rows[0].type,'expense');
assert.strictEqual(table.rows[1].amount,'1000.00');
assert.strictEqual(table.rows[1].type,'income');
assert(parseStatement([line('12/31 SHOP 2.00')], '2027-01').skipped[0].reason.includes('2026-12-31'));
assert(parseStatement([line('01/01 SHOP 2.00')], '2026-12').skipped[0].reason.includes('2027-01-01'));
const boundaries = parseStatement(['10/31','11/01','11/30','12/01'].map(date=>line(date+' SHOP 2.00')), '2026-11');
assert.deepStrictEqual(boundaries.rows.map(row=>row.date), ['2026-11-01','2026-11-30']);
assert.strictEqual(boundaries.skipped.length, 2);
assert.strictEqual(parseStatement([line('11/01 SHOP (10.00)')], '2026-11','bank').rows[0].type,'expense');
assert.strictEqual(parseStatement([line('11/01 SHOP 10.00')], '2026-11','bank').rows[0].type,'income');

const extracted = statementLines([
    {str:'12.34',transform:[1,0,0,1,400,700],width:30},
    {str:'SHOP',transform:[1,0,0,1,100,700],width:40},
    {str:'11/01',transform:[1,0,0,1,20,701],width:30},
    {str:'11/02 NEXT 5.00',transform:[1,0,0,1,20,680],width:150}
], 2);
assert.strictEqual(extracted[0].text,'11/01 SHOP 12.34');
assert.strictEqual(extracted[1].page,2);
assert.strictEqual(parseStatement(extracted,'2026-11').rows.length,2);
// Reproduce the Wells Fargo layout through the PDF.js text-item grouping path.
function wellsLine(cells, y, page = 2) {
    return statementLines(cells.map(([str, x, width = 40]) => ({
        str, width, transform:[1,0,0,1,x,y]
    })), page)[0];
}
function wellsTransaction(date, posted, reference, merchant, amount, x = 920) {
    return wellsLine([
        ['4609',40], [date,109], [posted,159], [reference,225,145],
        [merchant,381,280], [amount,x,32]
    ], 500);
}
const wells = parseStatement([
    line('Transactions (continued from previous page)', 2),
    wellsLine([['Card',40],['Trans',109],['Post',159],['Reference Number',225,120],
        ['Description',381,80],['Credits',807,45],['Charges',897,55]], 700),
    wellsLine([['Ending',40],['Date',109],['Date',159]], 685),
    line('Purchases, Balance Transfers & Other Charges', 2),
    wellsTransaction('03/08','03/09','2469216EK2YX6PYQE',"LOWES #01875* ATLANTA GA",'102.00'),
    wellsTransaction('03/16','03/16','2444500EWEJ4JWASD','WENDYS #239 HAPEVILLE GA','11.84'),
    wellsTransaction('03/18','03/18','2449216EX2X5SG5Q4','HEIFER INTL HEIFER.ORG AR','20.00'),
    wellsTransaction('03/23','03/23','2444571F28PXZZJQ0','KROGER #488 ATLANTA GA','16.38'),
    line('TOTAL PURCHASES, BALANCE TRANSFERS & OTHER CHARGES FOR THIS PERIOD $150.22', 2),
    line('Fees Charged', 2),
    line('TOTAL FEES CHARGED FOR THIS PERIOD $0.00', 2),
    line('Interest Charged', 2),
    line('INTEREST CHARGE ON PURCHASES 0.00', 2),
    line('INTEREST CHARGE ON CASH ADVANCES 0.00', 2),
    line('TOTAL INTEREST CHARGED FOR THIS PERIOD $0.00', 2),
    line('Payments and Other Credits', 2),
    wellsTransaction('03/24','03/25','2444571F28PXZZJQ1','MERCHANT REFUND','11.84',820),
    wellsTransaction('02/28','03/01','2444571F28PXZZJQ2','PRIOR MONTH','9.00')
], '2026-03');
assert.deepStrictEqual(wells.rows.map(row => [row.date,row.name,row.amount,row.type]), [
    ['2026-03-08',"LOWES #01875* ATLANTA GA",'102.00','expense'],
    ['2026-03-16','WENDYS #239 HAPEVILLE GA','11.84','expense'],
    ['2026-03-18','HEIFER INTL HEIFER.ORG AR','20.00','expense'],
    ['2026-03-23','KROGER #488 ATLANTA GA','16.38','expense'],
    ['2026-03-24','MERCHANT REFUND','11.84','income']
]);
assert(wells.rows.every(row => row.page === 2 && row.source.startsWith('4609 ')));
assert(wells.rows.every(row => !row.notes.some(note => note.includes('Income/expense inferred'))));
assert.strictEqual(wells.skipped.length, 1);
assert(wells.skipped[0].reason.includes('2026-02-28'));
assert.strictEqual(parseStatement([line('4609 03/08 03/09 2469216EK2YX6PYQE SHOP 102.00')], '2026-03').rows[0].name, 'SHOP');
assert.strictEqual(parseStatement([line('4609 ACCOUNT SUMMARY 150.22')], '2026-03').rows.length, 0);
const payment = parseStatement([line('04/02 04/02 F558300FC00CHGDDA AUTOMATIC PAYMENT - THANK YOU 74.43')], '2026-04');
assert.strictEqual(payment.rows[0].name, 'AUTOMATIC PAYMENT - THANK YOU');
assert.strictEqual(payment.rows[0].date, '2026-04-02');
const aprilPurchases = parseStatement([
    wellsTransaction('03/08','03/09','2469216EK2YX6PYQE','SHOP','102.00'),
    wellsTransaction('03/16','03/16','2444500EWEJ4JWASD','CAFE','11.84')
], '2026-04');
assert.strictEqual(aprilPurchases.rows.length, 0);
assert(statementMonthNotice(aprilPurchases.skipped).includes('2026-03 (2)'));
assert.strictEqual(statementMonthNotice([]), '');
assert.strictEqual(statementMonthNotice([{reason:'Date found, but no amount detected.'}]), '');
console.log('Statement parser tests passed.');
