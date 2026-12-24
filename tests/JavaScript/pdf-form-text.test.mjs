import test from 'node:test';
import assert from 'node:assert/strict';
import {BOLD, ITALIC, boxValue, dateDisplay, editStyles, formattedValue, isBoxedDate, layoutStyles, pickerValue, runs, toggleStyle}
    from '../../resources/js/pdf-form/text.js';

test('Date fields keep eight PDF digits regardless of the typed separator',()=>{
    const date={label:'Date de naissance',cells:8};
    assert(isBoxedDate(date));
    for (const value of ['15041990','15/04/1990','15-04-1990','15.04.1990','15 04 1990']) {
        assert.equal(boxValue(value,date),'15041990');
    }
    assert.equal(boxValue('15/0',date),'150');
    assert.equal(boxValue('AB-CD-01',{cells:8,label:'Code'}),'AB-CD-01');
    assert.equal(boxValue('15-04-1990',{cells:0}),'15-04-1990');
    assert.equal(dateDisplay('15041990','-'),'15-04-1990');
    assert.equal(dateDisplay('1504'),'1504');
});

test('Printed dates and times keep the original separators and round-trip through the picker',()=>{
    const date={pattern:'date',cells:8,label:'Du'}, time={pattern:'time',cells:4};
    for (const text of ['6/1/2027','06.01.2027','06012027','2027-01-06']) {
        assert.equal(boxValue(text,date),'06012027');
    }
    assert.equal(formattedValue('06012027',date),'06/01/2027');
    assert.equal(pickerValue('29022024',date),'2024-02-29');
    for (const invalid of ['31042026','29022027','15000000','01010000','0601202','15152026']) {
        assert.equal(pickerValue(invalid,date),'');
    }
    for (const text of ['9h30','09 H 30','09:30','0930']) assert.equal(boxValue(text,time),'0930');
    assert.equal(formattedValue('0930',time),'09:30');
    assert.equal(pickerValue('0000',time),'00:00');
    assert.equal(pickerValue('2359',time),'23:59');
    assert.equal(pickerValue('2400',time),'');
    assert.equal(pickerValue('0960',time),'');
    assert.equal(boxValue('09 h 30',{...time,cells:0}),'09 h 30');
    assert.equal(boxValue('08h30',date),'08h30');
    assert.equal(boxValue('A003',{cells:4}),'A003');
});

test('A telephone keyboard may insert separators, without changing unrelated codes',()=>{
    const phone={native:true,cells:10,label:'Téléphone portable'};
    assert.equal(boxValue('06 00 01 02 03',phone),'0600010203');
    assert.equal(boxValue('06-00-01-02-03',phone),'0600010203');
    assert.equal(boxValue('06.00.01.02.03',{...phone,cells:0}),'06.00.01.02.03');
    assert.equal(boxValue('12-34-5678',{native:true,cells:8,label:'Référence'}),'12-34-5678');
});

test('Overlapping styles survive editing and undoable layout changes',()=>{
    const bold=toggleStyle('',8,0,4,BOLD);
    const both=toggleStyle(bold,8,2,6,ITALIC);
    assert.equal(both,'11332200');
    assert.equal(toggleStyle(both,8,2,6,ITALIC),bold);
    assert.equal(toggleStyle(bold,8,0,4,BOLD),'');
    assert.deepEqual(runs('Abcd',both),[{text:'Ab',style:1},{text:'cd',style:3}]);
    assert.equal(editStyles(both,'abcdefgh','abcXdefgh'),'113332200');
    assert.equal(editStyles(both,'abcdefgh','abefgh'),'112200');
    const expanded=layoutStyles(both,'15041990','15/04/1990');
    assert.equal(layoutStyles(expanded,'15/04/1990','15041990'),both);
});
