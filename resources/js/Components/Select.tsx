import React, { Children, isValidElement, useMemo } from 'react';
import ComboSelect, { ComboSelectItem } from '@/Components/ComboSelect';

interface SelectOption {
    value: string | number;
    label: string;
}

interface SelectProps {
    label?: string;
    error?: string;
    options?: SelectOption[];
    value?: string | number | null;
    defaultValue?: string | number;
    onChange?: (event: React.ChangeEvent<HTMLSelectElement>) => void;
    onValueChange?: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    id?: string;
    name?: string;
    className?: string;
    children?: React.ReactNode;
}

export default function Select({
    label,
    error,
    options,
    value,
    defaultValue,
    onChange,
    onValueChange,
    placeholder = 'Select...',
    disabled = false,
    required = false,
    id,
    name,
    className,
    children,
}: SelectProps) {
    const { items, derivedPlaceholder } = useMemo(() => {
        if (options && options.length > 0) {
            return {
                items: options.map((opt) => ({
                    value: String(opt.value),
                    label: String(opt.label),
                })),
                derivedPlaceholder: placeholder,
            };
        }

        const extracted: ComboSelectItem[] = [];
        let emptyPlaceholder = placeholder;

        const walk = (nodes: React.ReactNode) => {
            Children.forEach(nodes, (child) => {
                if (!isValidElement(child)) return;
                const props = child.props as {
                    value?: string | number;
                    disabled?: boolean;
                    children?: React.ReactNode;
                };
                if (child.type === 'option') {
                    const optVal = props.value !== undefined ? String(props.value) : '';
                    const optLabel =
                        typeof props.children === 'string' || typeof props.children === 'number'
                            ? String(props.children)
                            : optVal;
                    if (optVal === '') {
                        emptyPlaceholder = optLabel || emptyPlaceholder;
                    } else {
                        extracted.push({
                            value: optVal,
                            label: optLabel,
                            disabled: Boolean(props.disabled),
                        });
                    }
                } else if (props.children) {
                    walk(props.children);
                }
            });
        };

        walk(children);
        return { items: extracted, derivedPlaceholder: emptyPlaceholder };
    }, [options, children, placeholder]);

    const currentVal = value !== undefined && value !== null ? String(value) : defaultValue !== undefined ? String(defaultValue) : '';

    return (
        <ComboSelect
            id={id}
            name={name}
            label={label}
            error={error}
            required={required}
            disabled={disabled}
            clearable={!required}
            placeholder={derivedPlaceholder}
            className={className}
            items={items}
            value={currentVal}
            onChange={(next) => {
                const nextVal = next ?? '';
                onValueChange?.(nextVal);
                if (onChange) {
                    onChange({
                        target: { value: nextVal, name: name ?? '' },
                        currentTarget: { value: nextVal, name: name ?? '' },
                    } as React.ChangeEvent<HTMLSelectElement>);
                }
            }}
        />
    );
}
