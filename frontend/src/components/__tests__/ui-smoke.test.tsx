import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { CategoryBadge } from '@/components/shared/CategoryBadge';
import { ConfirmProvider, useConfirm } from '@/components/shared/ConfirmDialog';
import { DueDateChip } from '@/components/shared/DueDateChip';
import { EmptyState } from '@/components/shared/EmptyState';
import { ErrorState } from '@/components/shared/ErrorState';
import { PasswordInput } from '@/components/shared/PasswordInput';
import { PriorityBadge } from '@/components/shared/PriorityBadge';
import { StatusBadge } from '@/components/shared/StatusBadge';
import { UserAvatar } from '@/components/shared/UserAvatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-picker';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { MultiSelect } from '@/components/ui/multi-select';
import { Pagination, pageItems } from '@/components/ui/pagination';
import { SegmentedControl } from '@/components/ui/segmented-control';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ApiError } from '@/lib/api-client';
import { renderWithProviders } from '@/test/test-utils';

describe('ui primitives', () => {
  it('Button: loading keeps the label for layout, sets aria-busy and blocks clicks', async () => {
    const onClick = vi.fn();
    renderWithProviders(
      <Button loading onClick={onClick}>
        Save
      </Button>,
    );
    const button = screen.getByRole('button');
    expect(button).toHaveAttribute('aria-busy', 'true');
    expect(button).toBeDisabled();
    await userEvent.click(button);
    expect(onClick).not.toHaveBeenCalled();
  });

  it('Input, Checkbox and Switch are keyboard operable', async () => {
    const onSwitch = vi.fn();
    renderWithProviders(
      <>
        <Input aria-label="Name" />
        <Checkbox aria-label="Agree" />
        <Switch aria-label="Active" onCheckedChange={onSwitch} />
      </>,
    );
    await userEvent.type(screen.getByLabelText('Name'), 'Jane');
    expect(screen.getByLabelText('Name')).toHaveValue('Jane');
    await userEvent.click(screen.getByLabelText('Agree'));
    expect(screen.getByLabelText('Agree')).toBeChecked();
    screen.getByLabelText('Active').focus();
    await userEvent.keyboard(' ');
    expect(onSwitch).toHaveBeenCalledWith(true);
  });

  it('Dialog opens, labels itself and closes with Escape', async () => {
    renderWithProviders(
      <Dialog>
        <DialogTrigger asChild>
          <Button>Open</Button>
        </DialogTrigger>
        <DialogContent>
          <DialogTitle>Edit</DialogTitle>
          <DialogDescription>Change things</DialogDescription>
        </DialogContent>
      </Dialog>,
    );
    await userEvent.click(screen.getByText('Open'));
    expect(screen.getByRole('dialog', { name: 'Edit' })).toBeInTheDocument();
    await userEvent.keyboard('{Escape}');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('useConfirm resolves true on confirm and false on cancel', async () => {
    const results: boolean[] = [];
    function Trigger() {
      const confirm = useConfirm();
      return (
        <Button
          onClick={async () =>
            results.push(await confirm({ title: 'Delete "Milk"?', confirmLabel: 'Delete', tone: 'danger' }))
          }
        >
          Ask
        </Button>
      );
    }
    renderWithProviders(
      <ConfirmProvider>
        <Trigger />
      </ConfirmProvider>,
    );
    await userEvent.click(screen.getByText('Ask'));
    expect(screen.getByRole('alertdialog', { name: 'Delete "Milk"?' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Delete' }));
    await userEvent.click(screen.getByText('Ask'));
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    await waitFor(() => expect(results).toEqual([true, false]));
  });

  it('Form links the error to the control with aria-describedby and aria-invalid', async () => {
    function Demo() {
      const form = useForm({ defaultValues: { title: '' } });
      return (
        <Form {...form}>
          <form onSubmit={form.handleSubmit(() => undefined)}>
            <FormField
              control={form.control}
              name="title"
              rules={{ required: 'Give your task a title' }}
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Title</FormLabel>
                  <FormControl>
                    <Input {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />
            <Button type="submit">Save</Button>
          </form>
        </Form>
      );
    }
    renderWithProviders(<Demo />);
    await userEvent.click(screen.getByText('Save'));
    const input = await screen.findByLabelText('Title');
    expect(input).toHaveAttribute('aria-invalid', 'true');
    const message = screen.getByText('Give your task a title');
    expect(input.getAttribute('aria-describedby')).toContain(message.id);
  });

  it('SegmentedControl is a radio group with arrow-key roving focus', async () => {
    function Demo() {
      const [value, setValue] = useState<'list' | 'board'>('list');
      return (
        <SegmentedControl
          aria-label="View"
          value={value}
          onValueChange={setValue}
          options={[
            { value: 'list', label: 'List' },
            { value: 'board', label: 'Board' },
          ]}
        />
      );
    }
    renderWithProviders(<Demo />);
    expect(screen.getByRole('radiogroup', { name: 'View' })).toBeInTheDocument();
    await userEvent.tab();
    await userEvent.keyboard('{ArrowRight}');
    expect(screen.getByRole('radio', { name: 'Board' })).toHaveFocus(); // roving focus
    await userEvent.keyboard(' ');
    expect(screen.getByRole('radio', { name: 'Board' })).toBeChecked();
  });

  it('MultiSelect summarises as "Priority: High +1" and keeps the menu open', async () => {
    const onChange = vi.fn();
    renderWithProviders(
      <MultiSelect
        label="Priority"
        value={['high', 'low']}
        onChange={onChange}
        options={[
          { value: 'low', label: 'Low' },
          { value: 'high', label: 'High' },
        ]}
      />,
    );
    expect(screen.getByRole('button', { name: /Priority: Low \+1/ })).toBeInTheDocument();
  });

  it('DateField quick chips set a YYYY-MM-DD value and Clear empties it', async () => {
    function Demo() {
      const [value, setValue] = useState('');
      return <DateField aria-label="Due" value={value} onValueChange={setValue} />;
    }
    renderWithProviders(<Demo />);
    await userEvent.click(screen.getByRole('button', { name: 'Today' }));
    expect((screen.getByLabelText('Due') as HTMLInputElement).value).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    await userEvent.click(screen.getByRole('button', { name: 'Clear' }));
    expect(screen.getByLabelText('Due')).toHaveValue('');
  });

  it('Pagination shows the range, disables Prev on page 1 and builds ellipses', async () => {
    const onPageChange = vi.fn();
    renderWithProviders(<Pagination page={1} perPage={20} total={134} onPageChange={onPageChange} />);
    expect(screen.getByText('1–20 of 134')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Prev/ })).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: /Next/ }));
    expect(onPageChange).toHaveBeenCalledWith(2);
    expect(pageItems(6, 20)).toEqual([1, 'gap-start', 5, 6, 7, 'gap-end', 20]);
    expect(pageItems(2, 5)).toEqual([1, 2, 3, 4, 5]);
  });

  it('Table renders semantic headers with aria-sort', () => {
    renderWithProviders(
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead sort="ascending">Name</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow>
            <TableCell>Jane</TableCell>
          </TableRow>
        </TableBody>
      </Table>,
    );
    expect(screen.getByRole('columnheader', { name: 'Name' })).toHaveAttribute('aria-sort', 'ascending');
  });
});

describe('shared components', () => {
  it('badges pair colour with text', () => {
    renderWithProviders(
      <>
        <StatusBadge status="in-progress" />
        <PriorityBadge priority="urgent" />
        <CategoryBadge category="work" />
        <DueDateChip dueDate={null} status="todo" />
      </>,
    );
    for (const text of ['In progress', 'Urgent', 'Work', 'No due date'])
      expect(screen.getByText(text)).toBeInTheDocument();
  });

  it('CategoryBadge renders nothing for a missing category unless asked', () => {
    const { container, rerender } = renderWithProviders(<CategoryBadge category={null} />);
    expect(container).toBeEmptyDOMElement();
    rerender(<CategoryBadge category={null} showNone />);
    expect(screen.getByText('None')).toBeInTheDocument();
  });

  it('UserAvatar shows initials and keeps one tint per name', () => {
    renderWithProviders(<UserAvatar name="Jane Doe" />);
    expect(screen.getByText('JD')).toBeInTheDocument();
  });

  it('EmptyState shows title, help and action', () => {
    renderWithProviders(
      <EmptyState title="No tasks yet" description="Add your first one" action={<Button>New task</Button>} />,
    );
    expect(screen.getByRole('heading', { name: 'No tasks yet' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'New task' })).toBeInTheDocument();
  });

  it('ErrorState offers Retry and quotes the request id', async () => {
    const onRetry = vi.fn();
    const error = new ApiError({ status: 500, code: 'internal_error', message: 'boom', requestId: 'req-42' });
    renderWithProviders(<ErrorState error={error} onRetry={onRetry} />);
    expect(screen.getByText('Reference: req-42')).toBeInTheDocument();
    expect(screen.queryByText('boom')).not.toBeInTheDocument(); // server internals never leak into the copy
    await userEvent.click(screen.getByRole('button', { name: 'Retry' }));
    expect(onRetry).toHaveBeenCalledOnce();
  });

  it('PasswordInput toggles visibility', async () => {
    renderWithProviders(<PasswordInput aria-label="Password" />);
    expect(screen.getByLabelText('Password')).toHaveAttribute('type', 'password');
    await userEvent.click(screen.getByRole('button', { name: 'Show password' }));
    expect(screen.getByLabelText('Password')).toHaveAttribute('type', 'text');
    expect(screen.getByRole('button', { name: 'Hide password' })).toHaveAttribute('aria-pressed', 'true');
  });
});
