import Swal from 'sweetalert2'

const BRAND = '#16355c'
const DANGER = '#b42318'

const Toast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 3200,
  timerProgressBar: true,
  customClass: { popup: 'll-toast' },
  didOpen: (el) => {
    el.addEventListener('mouseenter', Swal.stopTimer)
    el.addEventListener('mouseleave', Swal.resumeTimer)
  },
})

/** Small corner notification: toast('Saved'), toast('Problem', 'error'). */
export function toast(title, icon = 'success') {
  Toast.fire({ icon, title })
}

/** Confirmation dialog; resolves to true when the user agrees. */
export async function ask({ title, text, confirmText = 'Yes, continue', danger = false }) {
  const r = await Swal.fire({
    title,
    text,
    icon: danger ? 'warning' : 'question',
    showCancelButton: true,
    confirmButtonText: confirmText,
    cancelButtonText: 'Cancel',
    confirmButtonColor: danger ? DANGER : BRAND,
    cancelButtonColor: '#5b6676',
    reverseButtons: true,
    focusCancel: danger,
    customClass: { popup: 'll-swal' },
  })
  return r.isConfirmed
}

/** Blocking message with a title and details, for errors the user must read. */
export function alertBox(title, text, icon = 'error') {
  return Swal.fire({ title, text, icon, confirmButtonColor: BRAND, customClass: { popup: 'll-swal' } })
}
