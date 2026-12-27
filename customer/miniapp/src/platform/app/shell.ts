import { createElement } from 'react';
import { AppFrame } from '../../features/appshell/AppFrame';
import type { PlatformShell } from '../types';
import { Gate as SignInGate } from './Gate';
import { native } from './native';
import { routes, staffProfile } from './routes';

const onBack = (listener: () => void) => native().onBack(listener);
const toBackground = () => native().toBackground();

// The app's frame (the offline line, the system back, pull to refresh: features/appshell) is there on the sign-in
// screens too, so it stands around the gate
const Gate: PlatformShell['Gate'] = ({ children }) => createElement(AppFrame, { onBack, toBackground, children: createElement(SignInGate, null, children) });

export const shell: PlatformShell = { Gate, routes, staffProfile };
