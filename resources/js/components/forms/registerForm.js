import { submitForm } from "../../common/helpers";
import { email, matches, required, validateRules } from "../../common/validators";

export function registerForm({ successMessage = null } = {}) {
	const component = {
		form: {},
		formErrors: {},
		loading: false,
		message: null,
		successMessage,

		fieldValidators: {
			email: [required(), email()],
			countryCode: [required()],
			postalCode: [required()],
			newPassword: [required()],
			confirmPassword: [required(), matches(() => component.form.newPassword, "Passwords don't match")],
		},

		validate(name) {
			return validateRules(this, name);
		},

		async submit(event) {
			const { message, redirect } = await submitForm(this, event);
			this.message = message;

			if (redirect) window.location.assign(redirect);
		},
	};

	return component;
}
