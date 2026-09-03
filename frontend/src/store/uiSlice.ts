import { createSlice, type PayloadAction } from '@reduxjs/toolkit';

type Theme = 'light' | 'dark';

interface UiState {
  theme: Theme;
  sidebarOpen: boolean;
  commandPaletteOpen: boolean;
}

const savedTheme = (localStorage.getItem('sms_theme') as Theme) || 'light';

const initialState: UiState = {
  theme: savedTheme,
  sidebarOpen: false,
  commandPaletteOpen: false,
};

const uiSlice = createSlice({
  name: 'ui',
  initialState,
  reducers: {
    toggleTheme(state) {
      state.theme = state.theme === 'light' ? 'dark' : 'light';
      localStorage.setItem('sms_theme', state.theme);
    },
    setSidebarOpen(state, action: PayloadAction<boolean>) {
      state.sidebarOpen = action.payload;
    },
    setCommandPaletteOpen(state, action: PayloadAction<boolean>) {
      state.commandPaletteOpen = action.payload;
    },
  },
});

export const { toggleTheme, setSidebarOpen, setCommandPaletteOpen } = uiSlice.actions;
export default uiSlice.reducer;
