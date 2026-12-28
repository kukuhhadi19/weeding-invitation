use laravel::auth::{Authenticate, RedirectIfAuthenticated, RequireVerifiedEmail};
use laravel::http::middleware::{Throttle, ValidateSignature};
use laravel::prelude::*;

use crate::http::handlers::{
    admin, auth, dashboard, invitations, profile, quest, subscription, templates, transactions, welcome, wishes,
};
use crate::http::middleware::{ensure_active_user, ensure_admin, ensure_within_invitation_quota};

pub fn routes(route: &mut Router) {
    route.get("/", welcome::show);

    route
        .get("/login/magic/{user}", auth::magic_login)
        .middleware((ValidateSignature, Throttle::per_minute(6).bucket("magic-login")));

    route.middleware(RedirectIfAuthenticated).group(|route| {
        route.get("/login", auth::show_login);
        route.post("/login", auth::login);
        route
            .post("/login/magic", auth::send_magic_link)
            .middleware(Throttle::per_minute(6).bucket("magic-request"));
        route.get("/register", auth::show_register);
        route.post("/register", auth::register);
        route.get("/forgot-password", auth::show_forgot_password);
        route.post("/forgot-password", auth::send_reset_link);
        route.get("/reset-password/{token}", auth::show_reset_password);
        route.post("/reset-password", auth::reset_password);
    });

    route.middleware((Authenticate, ensure_active_user)).group(|route| {
        route.post("/logout", auth::logout);

        route.get("/verify-email", auth::verification_notice);
        route
            .post("/verify-email", auth::verification_resend)
            .middleware(Throttle::per_minute(6).bucket("verification-resend"));
        route
            .get("/verify-email/{id}/{hash}", auth::verify_email)
            .middleware(Throttle::per_minute(6).bucket("verification-verify"));

        route.get("/confirm-password", auth::show_confirm_password);
        route.post("/confirm-password", auth::confirm_password);

        route.get("/profile", profile::show);
        route.patch("/profile", profile::update_profile);
        route.put("/password", profile::update_password);
        route.delete("/profile", profile::destroy);
    });

    route
        .middleware((Authenticate, ensure_active_user, RequireVerifiedEmail))
        .group(|route| {
            route.get("/dashboard", dashboard::show);

            route.get("/templates", templates::index);
            route.get("/templates/{slug}/preview", templates::preview);
            route.get("/templates/{slug}/render", templates::render);
            route.get("/templates/{slug}/photobooth", quest::template_photobooth);

            route.get("/invitations", invitations::index);
            route
                .get("/invitations/create", invitations::create)
                .middleware(ensure_within_invitation_quota);
            route
                .post("/invitations", invitations::store)
                .middleware(ensure_within_invitation_quota);
            route.get("/invitations/{id}/edit", invitations::edit);
            route.patch("/invitations/{id}/couple", invitations::update_couple);
            route.patch("/invitations/{id}/autosave", invitations::update_couple);
            route.post(
                "/invitations/{id}/quest/greeting-audio",
                invitations::upload_quest_greeting_audio,
            );
            route.patch(
                "/invitations/{id}/quest/greeting-script",
                invitations::update_quest_greeting_script,
            );
            route.delete(
                "/invitations/{id}/quest/greeting-audio",
                invitations::delete_quest_greeting_audio,
            );
            route.patch("/invitations/{id}/events", invitations::sync_events);
            route.patch("/invitations/{id}/love-stories", invitations::sync_love_stories);
            route.patch("/invitations/{id}/gifts", invitations::sync_gifts);
            route.post("/invitations/{id}/gallery", invitations::upload_gallery);
            route.patch("/invitations/{id}/gallery/reorder", invitations::reorder_gallery);
            route.patch(
                "/invitations/{id}/gallery/{photo}/caption",
                invitations::update_gallery_caption,
            );
            route.delete("/invitations/{id}/gallery/{photo}", invitations::delete_gallery_photo);
            route.patch("/invitations/{id}/wishes/mode", invitations::update_wishes_mode);
            route.patch(
                "/invitations/{id}/wishes/{wish}/visibility",
                invitations::update_wish_visibility,
            );
            route.delete("/invitations/{id}/wishes/{wish}", invitations::delete_wish);
            route.post("/invitations/{id}/publish", invitations::publish);
            route.post("/invitations/{id}/unpublish", invitations::unpublish);
            route.patch("/invitations/{id}/privacy", invitations::update_privacy);
            route.delete("/invitations/{id}", invitations::destroy);
            route.get("/invitations/{id}/render", invitations::render);

            route.get("/subscription", subscription::show);
            route.post("/subscription/checkout", subscription::checkout);

            route.get("/transactions", transactions::index);
            route.post("/transactions/{id}/sync", transactions::sync);
        });

    route
        .middleware((Authenticate, ensure_active_user, RequireVerifiedEmail, ensure_admin))
        .prefix("/admin")
        .group(|route| {
            route.get("/dashboard", admin::dashboard::show);

            route.get("/users", admin::users::index);
            route.get("/users/{id}", admin::users::show);
            route.post("/users/{id}/toggle-active", admin::users::toggle_active);

            route.get("/categories", admin::categories::index);
            route.post("/categories", admin::categories::store);
            route.patch("/categories/{id}", admin::categories::update);
            route.post("/categories/{id}/toggle", admin::categories::toggle);
            route.delete("/categories/{id}", admin::categories::destroy);

            route.get("/templates", admin::templates::index);
            route.post("/templates/suggest", admin::templates::suggest_palette);
            route.post("/templates", admin::templates::store);
            route.patch("/templates/{id}", admin::templates::update);
            route.post("/templates/{id}/toggle", admin::templates::toggle);
            route.delete("/templates/{id}", admin::templates::destroy);
            route.get("/templates/{id}/preview", admin::templates::preview);
        });

    // Public Wall of Wishes, Quest Sapa Tamu, Virtual Photobooth & Private Unlock (before catch-all /{slug}).
    route.post("/{slug}/unlock", invitations::unlock);
    route.get("/{slug}/wishes", wishes::index);
    route.post("/{slug}/wishes", wishes::store);
    route.post("/{slug}/wishes/voice-note", wishes::store_voice_note);
    route.get("/{slug}/quest/greetings", quest::greetings_index);
    route.post("/{slug}/quest/greetings", quest::greetings_store);
    route.get("/{slug}/photobooth", quest::photobooth);

    // Catch-all public wedding invitation route MUST remain last.
    route.get("/{slug}", invitations::public_show);

    route.fallback(async || laravel::abort(404));
}
