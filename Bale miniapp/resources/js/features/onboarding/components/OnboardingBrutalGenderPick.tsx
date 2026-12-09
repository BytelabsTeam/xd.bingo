interface OnboardingBrutalGenderPickProps {
    disabled?: boolean;
    onSelect: (coreValue: 'Male' | 'Female', displayLabel: string) => void;
}

const OPTIONS: { coreValue: 'Male' | 'Female'; label: string }[] = [
    { coreValue: 'Male', label: 'پسر' },
    { coreValue: 'Female', label: 'دختر' },
];

export function OnboardingBrutalGenderPick({ disabled, onSelect }: OnboardingBrutalGenderPickProps) {
    return (
        <div className="ai-ob-brutal-gender" role="group" aria-label="جنسیت">
            {OPTIONS.map(({ coreValue, label }) => (
                <button
                    key={coreValue}
                    type="button"
                    className="ai-ob-brutal-gender__btn"
                    disabled={disabled}
                    onClick={() => onSelect(coreValue, label)}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}
