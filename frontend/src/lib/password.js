/** Same policy as the API (Password::defaults in AppServiceProvider). */
export function passwordProblem(pw) {
  if (!pw) return 'Create a password.'
  if (pw.length < 12) return 'Use at least 12 characters.'
  if (!/[a-z]/.test(pw) || !/[A-Z]/.test(pw)) return 'Use both upper- and lower-case letters.'
  if (!/\d/.test(pw)) return 'Add at least one number.'
  if (!/[^A-Za-z0-9]/.test(pw)) return 'Add at least one symbol.'
  return null
}
