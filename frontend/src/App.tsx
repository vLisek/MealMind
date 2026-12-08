import { Route, Routes } from 'react-router';
import { AppLayout } from './components/AppLayout';
import { ThemeProvider } from './theme/ThemeProvider';
import { HomeView } from './views/HomeView';
import { NotFoundView } from './views/NotFoundView';

export function App() {
  return (
    <ThemeProvider>
      <Routes>
        <Route element={<AppLayout />}>
          <Route index element={<HomeView />} />
          <Route path="*" element={<NotFoundView />} />
        </Route>
      </Routes>
    </ThemeProvider>
  );
}

export default App;
