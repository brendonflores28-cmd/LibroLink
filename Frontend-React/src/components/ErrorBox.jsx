// Shows the { errors: [{ message, source }] } shape returned by the API (Step 25).
export default function ErrorBox({ error }) {
  if (!error) return null
  const errors = error.errors?.length ? error.errors : [{ message: error.message }]
  return (
    <div className="errorbox" role="alert">
      {errors.map((e, i) => (
        <p key={i}>{e.message}</p>
      ))}
    </div>
  )
}
