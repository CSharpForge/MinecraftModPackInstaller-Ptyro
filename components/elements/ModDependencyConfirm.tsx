import React, { useState } from 'react';

export interface ResolvedDependency {
    source_project_id: string;
    source_file_id: string | null;
    display_name: string | null;
    file_name: string | null;
    required: boolean;
    version_verified: boolean;
}

interface Props {
    dependencies: ResolvedDependency[];
    installing: boolean;
    onConfirm: (selected: ResolvedDependency[]) => void;
    onCancel: () => void;
}

/**
 * Sibling to ModExclusionList, not a reuse of it - inverted semantics
 * (include, not exclude) and driven by a direct synchronous fetch rather
 * than a polled preview job. Required dependencies render as a non-removable
 * tag (the mod author declared them required; letting a user silently break
 * the mod by unchecking one is worse than the minor friction of an extra
 * jar). Optional dependencies get a real checkbox, unchecked by default.
 */
export default ({ dependencies, installing, onConfirm, onCancel }: Props) => {
    const [selected, setSelected] = useState<Set<string>>(new Set());

    const toggle = (projectId: string) => {
        setSelected((prev) => {
            const next = new Set(prev);
            next.has(projectId) ? next.delete(projectId) : next.add(projectId);
            return next;
        });
    };

    const required = dependencies.filter((dep) => dep.required);
    const optional = dependencies.filter((dep) => !dep.required);

    const confirm = () => {
        const chosen = dependencies.filter((dep) => dep.required || selected.has(dep.source_project_id));
        onConfirm(chosen);
    };

    return (
        <div>
            <h2 style={{ color: '#fff', marginTop: 0 }}>This mod has dependencies</h2>
            <p style={{ color: '#9aa1b1', fontSize: '0.85rem' }}>
                Required dependencies are always installed alongside it. Pick any optional ones you also want.
            </p>

            <div style={{ maxHeight: '320px', overflowY: 'auto', border: '1px solid #2a2e3f', borderRadius: '4px', marginBottom: '1rem' }}>
                {required.map((dep) => (
                    <div
                        key={dep.source_project_id}
                        style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', padding: '0.5rem 0.75rem', borderBottom: '1px solid #2a2e3f' }}
                    >
                        <span style={{ background: '#374151', color: '#fff', fontSize: '0.7rem', padding: '0.1rem 0.4rem', borderRadius: '3px' }}>
                            Required
                        </span>
                        <span style={{ color: '#fff' }}>{dep.display_name}</span>
                        {!dep.version_verified && (
                            <span style={{ color: '#eab308', fontSize: '0.7rem' }}>(compatibility not verified)</span>
                        )}
                    </div>
                ))}

                {optional.map((dep) => (
                    <label
                        key={dep.source_project_id}
                        style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', padding: '0.5rem 0.75rem', borderBottom: '1px solid #2a2e3f', cursor: 'pointer' }}
                    >
                        <input
                            type="checkbox"
                            checked={selected.has(dep.source_project_id)}
                            onChange={() => toggle(dep.source_project_id)}
                        />
                        <span style={{ color: '#fff' }}>{dep.display_name}</span>
                        <span style={{ color: '#6c7383', fontSize: '0.7rem' }}>optional</span>
                        {!dep.version_verified && (
                            <span style={{ color: '#eab308', fontSize: '0.7rem' }}>(compatibility not verified)</span>
                        )}
                    </label>
                ))}
            </div>

            <div style={{ display: 'flex', gap: '0.5rem' }}>
                <button
                    disabled={installing}
                    onClick={confirm}
                    style={{
                        background: installing ? '#2a2e3f' : '#2563eb',
                        color: '#fff',
                        border: 'none',
                        borderRadius: '4px',
                        padding: '0.5rem 1rem',
                        cursor: installing ? 'not-allowed' : 'pointer',
                    }}
                >
                    {installing ? 'Installing...' : `Install (${required.length + selected.size})`}
                </button>
                <button
                    disabled={installing}
                    onClick={onCancel}
                    style={{
                        background: 'none',
                        color: '#9aa1b1',
                        border: '1px solid #2a2e3f',
                        borderRadius: '4px',
                        padding: '0.5rem 1rem',
                        cursor: installing ? 'not-allowed' : 'pointer',
                    }}
                >
                    Skip dependencies
                </button>
            </div>
        </div>
    );
};
