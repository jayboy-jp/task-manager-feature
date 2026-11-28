import { Slot } from '@radix-ui/react-slot';
import {
  createContext,
  forwardRef,
  useContext,
  useId,
  type ComponentPropsWithoutRef,
  type ElementRef,
  type HTMLAttributes,
} from 'react';
import {
  Controller,
  FormProvider,
  useFormContext,
  useFormState,
  type ControllerProps,
  type FieldPath,
  type FieldValues,
} from 'react-hook-form';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** React Hook Form helpers: label, hint and error are wired together with `aria-describedby` / `aria-invalid`. */
export const Form = FormProvider;

interface FieldContextValue {
  name: string;
}
interface ItemContextValue {
  id: string;
}
const FieldContext = createContext<FieldContextValue | null>(null);
const ItemContext = createContext<ItemContextValue | null>(null);

export function FormField<
  TValues extends FieldValues = FieldValues,
  TName extends FieldPath<TValues> = FieldPath<TValues>,
>(props: ControllerProps<TValues, TName>) {
  return (
    <FieldContext.Provider value={{ name: props.name }}>
      <Controller {...props} />
    </FieldContext.Provider>
  );
}

export function useFormField() {
  const field = useContext(FieldContext);
  const item = useContext(ItemContext);
  const { getFieldState, control } = useFormContext();
  const formState = useFormState({ name: field?.name, control });
  if (!field || !item) throw new Error('useFormField must be used inside <FormField> and <FormItem>');
  const state = getFieldState(field.name, formState);
  return {
    name: field.name,
    id: item.id,
    controlId: `${item.id}-control`,
    descriptionId: `${item.id}-description`,
    messageId: `${item.id}-message`,
    ...state,
  };
}

export const FormItem = forwardRef<HTMLDivElement, HTMLAttributes<HTMLDivElement>>(
  ({ className, ...props }, ref) => {
    const id = useId();
    return (
      <ItemContext.Provider value={{ id }}>
        <div ref={ref} data-slot="form-item" className={cn('flex flex-col gap-1.5', className)} {...props} />
      </ItemContext.Provider>
    );
  },
);
FormItem.displayName = 'FormItem';

interface FormLabelProps extends ComponentPropsWithoutRef<typeof Label> {
  /** Optional fields say so; required ones carry no asterisk (docs/ux-spec.md 4). */
  optional?: boolean;
}

export const FormLabel = forwardRef<ElementRef<typeof Label>, FormLabelProps>(
  ({ className, optional, children, ...props }, ref) => {
    const { controlId } = useFormField();
    return (
      <Label ref={ref} htmlFor={controlId} className={className} {...props}>
        {children}
        {optional && <span className="ml-1.5 font-normal text-subtle-foreground">Optional</span>}
      </Label>
    );
  },
);
FormLabel.displayName = 'FormLabel';

export const FormControl = forwardRef<ElementRef<typeof Slot>, ComponentPropsWithoutRef<typeof Slot>>(
  (props, ref) => {
    const { controlId, descriptionId, messageId, error } = useFormField();
    return (
      <Slot
        ref={ref}
        id={controlId}
        aria-describedby={error ? `${descriptionId} ${messageId}` : descriptionId}
        aria-invalid={error ? true : undefined}
        {...props}
      />
    );
  },
);
FormControl.displayName = 'FormControl';

export const FormDescription = forwardRef<HTMLParagraphElement, HTMLAttributes<HTMLParagraphElement>>(
  ({ className, ...props }, ref) => {
    const { descriptionId } = useFormField();
    return (
      <p ref={ref} id={descriptionId} className={cn('text-xs text-muted-foreground', className)} {...props} />
    );
  },
);
FormDescription.displayName = 'FormDescription';

export const FormMessage = forwardRef<HTMLParagraphElement, HTMLAttributes<HTMLParagraphElement>>(
  ({ className, children, ...props }, ref) => {
    const { messageId, error } = useFormField();
    const body = error ? String(error.message ?? '') : children;
    if (!body) return null;
    return (
      <p
        ref={ref}
        id={messageId}
        role="alert"
        className={cn('text-xs font-medium text-danger-text', className)}
        {...props}
      >
        {body}
      </p>
    );
  },
);
FormMessage.displayName = 'FormMessage';
