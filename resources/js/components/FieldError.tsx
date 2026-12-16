export default function FieldError({ message }: { message: string | undefined }) {
    return message === undefined ? null : (
        <p role="alert" className="mt-1 text-sm text-destructive">
            {message}
        </p>
    );
}
