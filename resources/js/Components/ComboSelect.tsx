import React, { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { AlertCircle, Check, ChevronDown, Search, X } from 'lucide-react';
import { cn } from '@/lib/utils';

export type ComboSelectItem = {
    value: string;
    label: string;
    keywords?: string;
    disabled?: boolean;
};

interface ComboSelectProps {
    value?: string | null;
    onChange: (value: string | null) => void;
    items: ComboSelectItem[];
    placeholder?: string;
    disabled?: boolean;
    clearable?: boolean;
    className?: string;
    label?: string;
    error?: string;
    required?: boolean;
    id?: string;
    name?: string;
    size?: 'sm' | 'md';
}

const MAX_VISIBLE_ITEMS = 80;

export default function ComboSelect({
    value,
    onChange,
    items,
    placeholder = 'Search and select…',
    disabled = false,
    clearable = true,
    className,
    label,
    error,
    required,
    id,
    name,
    size = 'md',
}: ComboSelectProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlight, setHighlight] = useState(0);
    const [menuStyle, setMenuStyle] = useState<React.CSSProperties>({});

    const rootRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLDivElement>(null);
    const menuRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    const normalizedValue = value === undefined || value === null ? '' : String(value);

    const selected = useMemo(
        () => items.find((item) => String(item.value) === normalizedValue) ?? null,
        [items, normalizedValue],
    );

    const filtered = useMemo(() => {
        const tokens = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        if (tokens.length === 0) return items;

        return items.filter((item) => {
            const hay = `${item.label} ${item.keywords ?? ''}`.toLowerCase();
            return tokens.every((token) => hay.includes(token));
        });
    }, [items, query]);

    const visibleItems = useMemo(
        () => (filtered.length > MAX_VISIBLE_ITEMS ? filtered.slice(0, MAX_VISIBLE_ITEMS) : filtered),
        [filtered],
    );

    const updatePosition = useCallback(() => {
        const el = triggerRef.current;
        if (!el) return;

        const rect = el.getBoundingClientRect();
        const spaceBelow = window.innerHeight - rect.bottom;
        const spaceAbove = rect.top;
        const openAbove = spaceBelow < 220 && spaceAbove > spaceBelow;
        const maxHeight = Math.min(260, Math.max(120, (openAbove ? spaceAbove : spaceBelow) - 12));

        setMenuStyle({
            position: 'fixed',
            left: rect.left,
            width: Math.max(rect.width, 160),
            ...(openAbove
                ? { bottom: window.innerHeight - rect.top + 4 }
                : { top: rect.bottom + 4 }),
            maxHeight,
            zIndex: 9999,
        });
    }, []);

    useLayoutEffect(() => {
        if (!open) return;
        updatePosition();

        const handleReposition = () => updatePosition();
        window.addEventListener('resize', handleReposition);
        window.addEventListener('scroll', handleReposition, true);
        return () => {
            window.removeEventListener('resize', handleReposition);
            window.removeEventListener('scroll', handleReposition, true);
        };
    }, [open, updatePosition]);

    useEffect(() => {
        if (!open) return;

        const onMouseDown = (event: MouseEvent) => {
            const target = event.target as Node;
            if (!rootRef.current?.contains(target) && !menuRef.current?.contains(target)) {
                setOpen(false);
                setQuery('');
            }
        };
        document.addEventListener('mousedown', onMouseDown);
        return () => document.removeEventListener('mousedown', onMouseDown);
    }, [open]);

    useEffect(() => {
        setHighlight(0);
    }, [query, open]);

    useEffect(() => {
        if (!open || !menuRef.current) return;
        const menuEl = menuRef.current;
        const highlightedEl = menuEl.querySelector(`[data-combo-idx="${highlight}"]`) as HTMLElement | null;
        if (!highlightedEl) return;

        // Scroll only within the dropdown container so the outer page never jumps
        const itemTop = highlightedEl.offsetTop;
        const itemBottom = itemTop + highlightedEl.offsetHeight;
        const viewTop = menuEl.scrollTop;
        const viewBottom = viewTop + menuEl.clientHeight;

        if (itemTop < viewTop) {
            menuEl.scrollTop = itemTop;
        } else if (itemBottom > viewBottom) {
            menuEl.scrollTop = itemBottom - menuEl.clientHeight;
        }
    }, [highlight, open]);

    const selectItem = (item: ComboSelectItem | null) => {
        if (item?.disabled) return;
        onChange(item ? item.value : null);
        setQuery('');
        setOpen(false);
    };

    const displayValue = open ? query : (selected?.label ?? '');

    const dropdown =
        open && typeof document !== 'undefined'
            ? createPortal(
                  <div
                      ref={menuRef}
                      style={menuStyle}
                      role="listbox"
                      className="overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-xl"
                  >
                      {visibleItems.length === 0 ? (
                          <div className="px-3 py-3 text-center text-xs text-slate-400">No results found</div>
                      ) : (
                          <>
                              {visibleItems.map((item, index) => {
                                  const isSelected = String(item.value) === normalizedValue && normalizedValue !== '';
                                  const isHighlighted = index === highlight;

                                  return (
                                      <button
                                          key={`${item.value}-${index}`}
                                          type="button"
                                          role="option"
                                          aria-selected={isSelected}
                                          disabled={item.disabled}
                                          data-combo-idx={index}
                                          className={cn(
                                              'flex w-full items-center justify-between rounded-md px-2.5 py-2 text-left text-sm transition-colors',
                                              isHighlighted && !item.disabled && 'bg-emerald-50 text-emerald-900',
                                              isSelected && 'font-medium text-emerald-800',
                                              item.disabled && 'cursor-not-allowed opacity-50',
                                          )}
                                          onMouseEnter={() => setHighlight(index)}
                                          onMouseDown={(event) => {
                                              // Prevent input blur before click registers
                                              event.preventDefault();
                                              selectItem(item);
                                          }}
                                      >
                                          <span className="truncate">{item.label}</span>
                                          {isSelected && <Check className="h-3.5 w-3.5 shrink-0 text-emerald-600" />}
                                      </button>
                                  );
                              })}
                              {filtered.length > MAX_VISIBLE_ITEMS && (
                                  <div className="border-t border-slate-100 px-2.5 py-1.5 text-center text-[11px] text-slate-400">
                                      Showing {MAX_VISIBLE_ITEMS} of {filtered.length} — type to refine
                                  </div>
                              )}
                          </>
                      )}
                  </div>,
                  document.body,
              )
            : null;

    return (
        <div ref={rootRef} className={cn('relative w-full min-w-[8rem]', className)}>
            {label && (
                <label htmlFor={id} className="mb-1 block text-sm font-medium text-gray-700">
                    {label}
                    {required && <span className="ml-1 text-red-500">*</span>}
                </label>
            )}
            {name && <input type="hidden" name={name} value={normalizedValue} />}
            <div
                ref={triggerRef}
                className={cn(
                    'flex items-center gap-2 rounded-lg border bg-white px-2.5 text-sm shadow-sm transition-all',
                    size === 'sm' ? 'h-8 text-xs' : 'h-9 text-sm',
                    error
                        ? 'border-red-500 focus-within:border-red-500 focus-within:ring-2 focus-within:ring-red-500/15'
                        : open
                          ? 'border-emerald-500 ring-2 ring-emerald-500/15'
                          : 'border-slate-200 hover:border-slate-300 focus-within:border-emerald-500 focus-within:ring-2 focus-within:ring-emerald-500/15',
                    disabled && 'pointer-events-none bg-slate-50 opacity-60',
                )}
            >
                <Search className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                <input
                    ref={inputRef}
                    id={id}
                    role="combobox"
                    aria-expanded={open}
                    aria-autocomplete="list"
                    value={displayValue}
                    disabled={disabled}
                    placeholder={selected ? selected.label : placeholder}
                    className="min-w-0 flex-1 bg-transparent text-slate-800 outline-none placeholder:text-slate-400"
                    onFocus={() => {
                        setOpen(true);
                        setQuery('');
                    }}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        if (!open) setOpen(true);
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            setOpen(true);
                            setHighlight((index) => Math.min(index + 1, Math.max(visibleItems.length - 1, 0)));
                        } else if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            setHighlight((index) => Math.max(index - 1, 0));
                        } else if (event.key === 'Enter') {
                            if (open) {
                                event.preventDefault();
                                if (visibleItems[highlight]) selectItem(visibleItems[highlight]);
                            }
                        } else if (event.key === 'Escape' || event.key === 'Tab') {
                            setOpen(false);
                            setQuery('');
                        }
                    }}
                />
                {clearable && selected && normalizedValue !== '' && !disabled && (
                    <button
                        type="button"
                        tabIndex={-1}
                        className="flex h-5 w-5 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        onMouseDown={(event) => {
                            event.preventDefault();
                            event.stopPropagation();
                            selectItem(null);
                            inputRef.current?.focus();
                        }}
                        title="Clear"
                    >
                        <X className="h-3 w-3" />
                    </button>
                )}
                <button
                    type="button"
                    tabIndex={-1}
                    className="flex items-center text-slate-400"
                    onMouseDown={(event) => {
                        event.preventDefault();
                        if (open) {
                            setOpen(false);
                            setQuery('');
                        } else {
                            setOpen(true);
                            inputRef.current?.focus();
                        }
                    }}
                >
                    <ChevronDown className={cn('h-3.5 w-3.5 transition-transform', open && 'rotate-180 text-emerald-600')} />
                </button>
            </div>
            {error && (
                <p className="mt-1 flex items-center gap-1 text-sm text-red-600">
                    <AlertCircle className="h-4 w-4 shrink-0" />
                    {error}
                </p>
            )}
            {dropdown}
        </div>
    );
}
