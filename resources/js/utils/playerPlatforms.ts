import type { PlayerPlatform } from '@/Types/Settings'
import windowsLogo from '@/assets/platforms/windows.svg'
import appleLogo from '@/assets/platforms/apple.svg'
import playstationLogo from '@/assets/platforms/playstation.svg'
import steamLogo from '@/assets/platforms/steam.svg'
import xboxLogo from '@/assets/platforms/xbox.svg'
import switchLogo from '@/assets/platforms/nintendo-switch.svg'

export const playerPlatforms = [
    { value: 'pc', label: 'Windows', logo: windowsLogo },
    { value: 'mac', label: 'Mac', logo: appleLogo },
    { value: 'ps5', label: 'PS5 / PS4', logo: playstationLogo },
    { value: 'steam', label: 'Steam', logo: steamLogo },
    { value: 'xbox', label: 'Xbox Series X|S', logo: xboxLogo },
    { value: 'switch', label: 'Nintendo Switch 2', logo: switchLogo },
] satisfies { value: PlayerPlatform; label: string; logo: string }[]
