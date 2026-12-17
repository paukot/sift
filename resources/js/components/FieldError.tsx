export default function FieldError({ message, id }: { message: string | undefined; id?: string }) {
    return message === undefined ? null : (
        <p id={id} role="alert" className="text-xs leading-5 font-medium text-destructive">
            {message}
        </p>
    );
}
