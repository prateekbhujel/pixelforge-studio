import assert from 'node:assert/strict';
import test from 'node:test';
import { estimateCost } from '../../resources/js/lib/pricing.js';

test('the displayed estimate and hold keep every billable nanodollar for a Unicode prompt', () => {
    const pricing = {
        tokens: {
            characters_per_text_token: 4,
            variance_scale: 10000,
            text_token_variance_bps: 1500,
            per_reference_image: 765,
            output: { medium: { '1536x1024': 1650 } },
            reasoning: { medium: { min: 200, max: 2000 } },
        },
        rates_nanodollars_per_million: {
            input_text_tokens: '5000000000',
            input_image_tokens: '10000000000',
            output_tokens: '40000000000',
            reasoning_tokens: '12500000000',
        },
        markup_percent: 25,
    };

    const estimate = estimateCost('Fog🌙', '1536x1024', 'medium', 0, pricing);

    assert.equal(estimate.expectedInputTextTokens, 1);
    assert.equal(estimate.expectedBilledNano, 99693750n);
    assert.equal(estimate.expectedBilledDisplay, '$0.09969375');
    assert.equal(estimate.maxBilledNano, 113762500n);
    assert.equal(estimate.maxBilledDisplay, '$0.1137625');
});
