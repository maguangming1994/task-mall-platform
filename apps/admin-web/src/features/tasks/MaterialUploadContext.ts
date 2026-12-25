import { createContext, type ComponentType } from 'react'
import { Modal, type ModalProps } from 'antd'

// Legacy admin keeps its modal. The independent admin supplies a page layout.
export const MaterialUploadContext = createContext<ComponentType<ModalProps>>(Modal)
