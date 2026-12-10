import assert from 'node:assert/strict';
import test from 'node:test';
import {
    editableDecimal,
    formatDecimalQuantity,
    formatInventoryQuantity,
} from './presentation.ts';

test('NUMERIC quantities retain every significant digit', () => {
    assert.equal(
        formatDecimalQuantity('99999999999999.000001'),
        '99.999.999.999.999,000001',
    );
    assert.equal(formatDecimalQuantity('-0.000000'), '0');
    assert.equal(formatDecimalQuantity('1000.125000'), '1.000,125');
    assert.equal(formatDecimalQuantity('invalid'), 'invalid');
});
test('physical units are readable without converting quantities to Number', () => {
    assert.equal(formatInventoryQuantity('1.000000', 'unit'), '1 unidad');
    assert.equal(formatInventoryQuantity('12.000000', 'unit'), '12 unidades');
    assert.equal(formatInventoryQuantity('1.000125', 'kg'), '1,000125 kg');
});
test('editableDecimal prefills drop trailing zeros but keep the backend dot', () => {
    // Stored NUMERIC values arrive padded to the column scale.
    assert.equal(editableDecimal('60.000000'), '60');
    assert.equal(editableDecimal('4000.000000'), '4000');
    assert.equal(editableDecimal('1.050000'), '1.05');
    assert.equal(editableDecimal('0.500000'), '0.5');
    // An empty prefill (no stored value) stays empty, never 'NaN' or '.'.
    assert.equal(editableDecimal(''), '');
    // A whole number without a fraction is left untouched.
    assert.equal(editableDecimal('100'), '100');
});
