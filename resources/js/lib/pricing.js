const NANODOLLARS_PER_USD = 1_000_000_000n;
const MILLION = 1_000_000n;

export function countUnicodeChars(text) {
    if (!text) {
        return 0;
    }

    return [...text].length;
}

function tokensCostNanodollars(tokens, rateNanoPerMillion) {
    const t = BigInt(tokens);
    if (t <= 0n) {
        return 0n;
    }

    const rate = BigInt(rateNanoPerMillion);
    const wholePerToken = rate / MILLION;
    const remPerToken = rate % MILLION;

    let cost = t * wholePerToken;
    if (remPerToken > 0n) {
        cost += (t * remPerToken + 500_000n) / MILLION;
    }

    return cost;
}

export function applyMarkupPercent(nanodollars, percent) {
    const n = BigInt(nanodollars);
    const p = BigInt(percent);
    if (n <= 0n || p <= 0n) {
        return n;
    }

    const wholeMarkup = (n / 100n) * p;
    const remainder = (n % 100n) * p;
    const markup = wholeMarkup + (remainder + 99n) / 100n;

    return n + markup;
}

export function formatNanodollars(nanodollars, minDecimals = 2, maxDecimals = 6) {
    const value = BigInt(nanodollars);
    const negative = value < 0n;
    const abs = negative ? -value : value;

    const whole = abs / NANODOLLARS_PER_USD;
    const fractionFull = (abs % NANODOLLARS_PER_USD).toString().padStart(9, '0');
    const trimmed = fractionFull.replace(/0+$/, '');
    const decimals = Math.max(minDecimals, Math.min(maxDecimals, trimmed.length));
    const fraction = fractionFull.slice(0, decimals);

    const wholeFormatted = whole.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const formatted = decimals > 0 ? `${wholeFormatted}.${fraction}` : wholeFormatted;

    return negative ? `-$${formatted}` : `$${formatted}`;
}

export function formatExactNanodollars(nanodollars) {
    const value = BigInt(nanodollars);
    const negative = value < 0n;
    const abs = negative ? -value : value;

    const whole = (abs / NANODOLLARS_PER_USD).toString();
    const fraction = (abs % NANODOLLARS_PER_USD).toString().padStart(9, '0');

    return negative ? `-$${whole}.${fraction}` : `$${whole}.${fraction}`;
}

export function estimateCost(prompt, size, quality, referenceCount, pricing) {
    if (!pricing || !pricing.tokens || !pricing.rates_nanodollars_per_million) {
        return null;
    }

    const charsPerToken = pricing.tokens.characters_per_text_token;
    const varianceBps = BigInt(pricing.tokens.text_token_variance_bps);
    const varianceScale = BigInt(pricing.tokens.variance_scale);
    const perReferenceImage = pricing.tokens.per_reference_image;

    const charCount = countUnicodeChars(prompt);
    const expectedInputTextTokens = charCount === 0
        ? 0
        : Math.floor((charCount + charsPerToken - 1) / charsPerToken);

    const maxInputTextTokens = expectedInputTextTokens === 0
        ? 0
        : Number(
            (BigInt(expectedInputTextTokens) * (varianceScale + varianceBps) + (varianceScale - 1n))
            / varianceScale,
        );

    const inputImageTokens = referenceCount * perReferenceImage;
    const outputTokens = pricing.tokens.output?.[quality]?.[size] ?? 0;
    const reasoningRange = pricing.tokens.reasoning?.[quality] ?? { min: 0, max: 0 };
    const minReasoningTokens = reasoningRange.min;
    const maxReasoningTokens = reasoningRange.max;
    const expectedReasoningTokens = Math.floor((minReasoningTokens + maxReasoningTokens) / 2);

    const rates = pricing.rates_nanodollars_per_million;
    const markupPercent = pricing.markup_percent ?? 25;

    const expectedTextCost = tokensCostNanodollars(expectedInputTextTokens, rates.input_text_tokens);
    const maxTextCost = tokensCostNanodollars(maxInputTextTokens, rates.input_text_tokens);
    const imageCost = tokensCostNanodollars(inputImageTokens, rates.input_image_tokens);
    const outputCost = tokensCostNanodollars(outputTokens, rates.output_tokens);
    const expectedReasoningCost = tokensCostNanodollars(expectedReasoningTokens, rates.reasoning_tokens);
    const maxReasoningCost = tokensCostNanodollars(maxReasoningTokens, rates.reasoning_tokens);

    const expectedProviderNano = expectedTextCost + imageCost + outputCost + expectedReasoningCost;
    const maxProviderNano = maxTextCost + imageCost + outputCost + maxReasoningCost;
    const expectedBilledNano = applyMarkupPercent(expectedProviderNano, markupPercent);
    const maxBilledNano = applyMarkupPercent(maxProviderNano, markupPercent);

    return {
        charCount,
        expectedInputTextTokens,
        maxInputTextTokens,
        inputImageTokens,
        outputTokens,
        minReasoningTokens,
        expectedReasoningTokens,
        maxReasoningTokens,
        markupPercent,
        expectedProviderNano,
        expectedBilledNano,
        maxProviderNano,
        maxBilledNano,
        expectedProviderDisplay: formatNanodollars(expectedProviderNano, 4, 6),
        expectedBilledDisplay: formatNanodollars(expectedBilledNano, 4, 6),
        maxProviderDisplay: formatNanodollars(maxProviderNano, 4, 6),
        maxBilledDisplay: formatNanodollars(maxBilledNano, 4, 6),
    };
}
