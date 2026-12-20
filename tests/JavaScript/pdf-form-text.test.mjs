import test from 'node:test';
import assert from 'node:assert/strict';
import {BOLD, ITALIC, boxValue, dateDisplay, editStyles, isBoxedDate, layoutStyles, runs, toggleStyle}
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
