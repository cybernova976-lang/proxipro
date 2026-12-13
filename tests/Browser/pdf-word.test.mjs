import assert from 'node:assert/strict';
import test from 'node:test';
import { readLayout, structure, tsvWords } from '../../resources/js/pdf-word/layout.js';
import { tableRows } from '../../resources/js/pdf-word/tables.js';
import { makeWord, wordName } from '../../resources/js/pdf-word/word.js';
import { inspect } from '../../resources/js/pdf-word/reader.js';

const word = (text,x,y,confidence=96) => ({text,x,y,w:55,h:12,confidence});
const page = lines => ({lines, text: lines.map(l=>l.text).join('\n')});

test('Les signatures de fichier sont vérifiées avant tout décodage', async () => {
    assert.equal(await inspect(new Blob(['%PDF-1.6 test'])), 'pdf');
    assert.equal(await inspect(new Blob([Uint8Array.of(255,216,255,1)])), 'jpg');
    assert.equal(await inspect(new Blob([Uint8Array.of(137,80,78,71)])), 'png');
    await assert.rejects(inspect(new Blob(['document'],{type:'application/pdf'})), /PDF/);
    await assert.rejects(inspect(new Blob([])), /vide/);
    await assert.rejects(inspect({size:21*1024*1024}), /20 Mo/);
});

test('Les lignes de faible confiance sont repérables, les accents et les nombres sont conservés', () => {
    const words = tsvWords('5\t1\t1\t1\t1\t1\t205\t27\t104\t14\t81\tFrançais\n5\t1\t1\t1\t2\t1\t185\t52\t112\t12\t38\t36,50€\n');
    const lines = readLayout(words,500,700);
    assert.deepEqual(lines.map(l=>l.text),['Français','36,50€']);
    assert.ok(lines[0].centered && !lines[0].uncertain && lines[1].uncertain);
});

test('Les colonnes sont remises dans le sens de lecture et restent modifiables après une insertion', () => {
    const lines=readLayout([word('Désignation',10,20),word('Plants',10,55),word('Prix',320,21),word('7,50',320,56)],500,800);
    const edited=page(lines);
    edited.text+='\nNouvelle ligne';
    const blocks=structure(edited);
    assert.deepEqual(blocks[0].table, [['Désignation','Prix'],['Plants','7,50']]);
    assert.equal(blocks[1].text,'Nouvelle ligne');
    assert.equal(structure(page(lines.slice(0,1)))[0].table,undefined);
});

test('Une grille imprimée conserve les cellules sur plusieurs lignes', () => {
    const data=new Uint8ClampedArray(500*700*4).fill(255);
    for(let y=100;y<=200;y++) for(let x=50;x<=450;x++) {
        if([50,220,450].includes(x)||[100,130,200].includes(y)) data[(y*500+x)*4+1]=20;
    }
    const rules=tableRows(data,500,700);
    assert.equal(rules.length,2);
    const lines=readLayout([word('Objet',70,110),word('Détail',267,110),word('Avis',70,145),word('Texte',265,145),word('suite',265,174)],500,700,rules);
    assert.deepEqual(structure(page(lines))[0].table,[['Objet','Détail'],['Avis','Texte\nsuite']]);
});

test('Le fichier Word généré contient une archive DOCX et gère les noms de fichier et les caractères spéciaux',async ()=>{
    assert.equal(wordName('Inscription.2026.pdf'),'Inscription.2026.docx');
    assert.equal(wordName('/.pdf'),'_.docx');
    const doc = await makeWord([{text:'Déjà <lu> & corrigé\u0000',lines:[]}, {text:'École',lines:[],landscape:true}],'fra');
    assert.ok(doc.size>5000);
    assert.deepEqual([...new Uint8Array(await doc.slice(0,2).arrayBuffer())],[80,75]);
});
