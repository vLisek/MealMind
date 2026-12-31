import { Route, Routes } from 'react-router';
import {
  AuthProvider,
  RequireAdmin,
  RequireAuth,
  RequireGuest,
  RequireTwoFactorChallenge,
} from './auth';
import { ProtectedLayout, PublicLayout } from './layouts';
import { ThemeProvider } from './theme/ThemeProvider';
import { AdminIngredientDetailView } from './views/AdminIngredientDetailView';
import {
  AdminIngredientCreateView,
  AdminIngredientEditView,
} from './views/AdminIngredientFormView';
import { AdminIngredientsView } from './views/AdminIngredientsView';
import { AdminView } from './views/AdminView';
import { ForgotPasswordView } from './views/ForgotPasswordView';
import { HomeView } from './views/HomeView';
import { LoginView } from './views/LoginView';
import { MyRecipesView } from './views/MyRecipesView';
import { NotFoundView } from './views/NotFoundView';
import { ProfileView } from './views/ProfileView';
import { PublicCatalogView } from './views/PublicCatalogView';
import { PublicRecipeDetailView, RecipeDetailView } from './views/RecipeDetailView';
import { RecipeCreateView, RecipeEditView } from './views/RecipeFormView';
import { RecipeImportView } from './views/RecipeImportView';
import { RegisterView } from './views/RegisterView';
import { ResetPasswordView } from './views/ResetPasswordView';
import { TwoFactorSettingsView } from './views/TwoFactorSettingsView';
import { TwoFactorVerifyView } from './views/TwoFactorVerifyView';

export function App() {
  return (
    <ThemeProvider>
      <AuthProvider>
        <Routes>
          <Route element={<PublicLayout />}>
            <Route index element={<HomeView />} />
            <Route path="/catalog" element={<PublicCatalogView />} />
            <Route path="/catalog/:recipeId" element={<PublicRecipeDetailView />} />
          </Route>

          <Route element={<PublicLayout contentWidth="narrow" />}>
            <Route element={<RequireGuest />}>
              <Route path="/login" element={<LoginView />} />
              <Route path="/register" element={<RegisterView />} />
              <Route path="/forgot-password" element={<ForgotPasswordView />} />
            </Route>
            <Route path="/reset-password" element={<ResetPasswordView />} />
            <Route element={<RequireTwoFactorChallenge />}>
              <Route path="/login/2fa" element={<TwoFactorVerifyView />} />
            </Route>
          </Route>

          <Route element={<ProtectedLayout />}>
            <Route element={<RequireAuth />}>
              <Route path="/recipes" element={<MyRecipesView />} />
              <Route path="/recipes/new" element={<RecipeCreateView />} />
              <Route path="/recipes/import" element={<RecipeImportView />} />
              <Route path="/recipes/:recipeId/edit" element={<RecipeEditView />} />
              <Route path="/recipes/:recipeId" element={<RecipeDetailView />} />
              <Route path="/profile" element={<ProfileView />} />
              <Route path="/security/2fa" element={<TwoFactorSettingsView />} />
              <Route element={<RequireAdmin />}>
                <Route path="/admin" element={<AdminView />} />
                <Route path="/admin/ingredients" element={<AdminIngredientsView />} />
                <Route path="/admin/ingredients/new" element={<AdminIngredientCreateView />} />
                <Route
                  path="/admin/ingredients/:ingredientId/edit"
                  element={<AdminIngredientEditView />}
                />
                <Route
                  path="/admin/ingredients/:ingredientId"
                  element={<AdminIngredientDetailView />}
                />
              </Route>
            </Route>
          </Route>

          <Route element={<PublicLayout />}>
            <Route path="*" element={<NotFoundView />} />
          </Route>
        </Routes>
      </AuthProvider>
    </ThemeProvider>
  );
}

export default App;
