import type { ReactNode } from 'react';
import FieldError from '@/components/FieldError';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type FormFieldProps = {
    label: ReactNode;
    htmlFor?: string;
    hint?: ReactNode;
    error?: string;
    required?: boolean;
    className?: string;
    children: ReactNode;
};

/**
 * Standard form field wrapper: sentence-case label, control slot, readable helper hint, and inline validation error.
 */
export default function FormField({ label, htmlFor, hint, error, required = false, className, children }: FormFieldProps) {
    return (
        <div className={cn('flex flex-col gap-1.5', className)}>
            <Label htmlFor={htmlFor}>
                <span>{label}</span>
                {required && (
                    <span className="text-destructive" aria-hidden="true">
                        *
                    </span>
                )}
            </Label>
            {children}
            {hint !== undefined && <p className="text-xs leading-5 text-muted-foreground">{hint}</p>}
            <FieldError message={error} />
        </div>
    );
}
