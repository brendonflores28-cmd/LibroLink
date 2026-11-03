/** Message under a form field; shows the 422 text for that field. */
export default function FieldError({ error, name }) {
  const message = error?.fields?.[name]
  return message ? <span className="field-error" role="alert">{message}</span> : null
}
