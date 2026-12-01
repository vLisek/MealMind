import { Route, Routes } from 'react-router';
import { AppLayout } from './components/AppLayout';
import { HomeView } from './views/HomeView';
import { NotFoundView } from './views/NotFoundView';

export function App() {
  return (
    <Routes>
      <Route element={<AppLayout />}>
        <Route index element={<HomeView />} />
        <Route path="*" element={<NotFoundView />} />
      </Route>
    </Routes>
  );
}

export default App;
