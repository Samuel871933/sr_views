import { createRoot } from 'react-dom/client';
import {
  ModuleRegistry, InfiniteRowModelModule, TextFilterModule, NumberFilterModule, DateFilterModule, CustomFilterModule,
  RowSelectionModule, TextEditorModule, NumberEditorModule, DateEditorModule, CheckboxEditorModule, SelectEditorModule,
  ColumnApiModule, TooltipModule, LocaleModule, CellStyleModule,
} from 'ag-grid-community';
import App from './App.jsx';
import './app.css';

// Only the grid features we use (AllCommunityModule would triple the bundle).
ModuleRegistry.registerModules([
  InfiniteRowModelModule, TextFilterModule, NumberFilterModule, DateFilterModule, CustomFilterModule,
  RowSelectionModule, TextEditorModule, NumberEditorModule, DateEditorModule, CheckboxEditorModule, SelectEditorModule,
  ColumnApiModule, TooltipModule, LocaleModule, CellStyleModule,
]);
createRoot(document.getElementById('sr-views-app')).render(<App />);
