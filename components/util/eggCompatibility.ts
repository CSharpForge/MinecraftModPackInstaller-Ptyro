export interface EggCompatibility {
    result: 'match' | 'mismatch' | 'unknown';
    matched_on: string[];
    reasons: string[];
}

export const compatibilityColor: Record<EggCompatibility['result'], string> = {
    match: '#22c55e',
    mismatch: '#eab308',
    unknown: '#9aa1b1',
};

export const compatibilityLabel: Record<EggCompatibility['result'], string> = {
    match: 'Looks compatible with your server’s egg',
    mismatch: 'May not match your server’s egg/mod loader',
    unknown: 'Could not determine your server’s mod loader',
};
