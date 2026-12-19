import { createBlock } from '@wordpress/blocks';

export const MAX_ITEMS = 50;
export const ITEM_NAME = 'cocoon-blocks/timeline-item';

// 小数や指数表記、空欄を整数に丸めないための入力値の確認
export function parseItemCount( value ) {
  if ( ! /^[0-9]+$/.test( value ) ) {
    return null;
  }
  const count = Number( value );
  return count >= 1 && count <= MAX_ITEMS ? count : null;
}

// 画面の再表示をまたぐ保存済みIDと、表示中だけ必要な監視情報の分離
const savedTimelines = new WeakMap();
const timelines = new WeakMap();

function getSavedIds( registry, clientId, blocks ) {
  const owner = registry.select( 'core/editor' ) || registry;
  let saved = savedTimelines.get( owner );
  if ( blocks.length > MAX_ITEMS ) {
    if ( ! saved ) {
      saved = new Map();
      savedTimelines.set( owner, saved );
    }
    // 編集モードを切り替える前の、削除の取り消しに必要なIDの保持
    const ids = saved.get( clientId ) || new Set();
    for ( const block of blocks ) {
      ids.add( block.clientId );
    }
    saved.set( clientId, ids );
  }
  return saved?.get( clientId );
}

function exceedsLimit( { previous, next, saved, kept } ) {
  return (
    ! kept &&
    next.length > MAX_ITEMS &&
    next.length > previous.length &&
    ! next.every( ( block ) => saved?.has( block.clientId ) )
  );
}

// 上限を超えた追加だけの除外と、移動元への最新の内容の差し戻し
function rejectOverflow( changes, editor ) {
  const rejected = new Map();
  // 移動元への復元で別の親も上限を超えた場合の再判定
  let target = changes.find( exceedsLimit );
  while ( target ) {
    const original = new Set(
      target.previous.map( ( block ) => block.clientId )
    );
    const incoming = new Map();
    for ( const block of target.next ) {
      if ( ! original.has( block.clientId ) ) {
        incoming.set( block.clientId, block );
        rejected.set( block.clientId, target.id );
      }
    }
    // 既存項目の本文・ロック・並び順を保つための変更後のブロックの使用
    const isOriginal = ( block ) => original.has( block.clientId );
    // 別の親に残っているIDの二重登録を避けるための取り外しと再配置の分離
    target.kept = target.current.filter( isOriginal );
    target.next =
      target.current === target.next
        ? target.kept
        : target.next.filter( isOriginal );
    for ( const source of changes ) {
      const restored = [ ...source.next ];
      source.previous.forEach( ( block, index ) => {
        const moved = incoming.get( block.clientId );
        if ( moved ) {
          restored.splice( index, 0, moved );
        } else if ( source === target && ! editor.getBlock( block.clientId ) ) {
          // 選択範囲への貼り付けで置き換えられた元の項目の保護
          restored.splice( index, 0, block );
        }
      } );
      if ( restored.length !== source.next.length ) {
        source.next = restored;
      }
    }
    target = changes.find( exceedsLimit );
  }
  return rejected;
}

export function watchTimeline( registry, clientId ) {
  const editor = registry.select( 'core/block-editor' );
  const actions = registry.dispatch( 'core/block-editor' );
  let state = timelines.get( registry );
  if ( ! state ) {
    state = {
      lists: new Map(),
      unsubscribe: registry.subscribe( sync, 'core/block-editor' ),
    };
    timelines.set( registry, state );
  }
  const { lists } = state;
  const blocks = editor.getBlocks( clientId );
  lists.set( clientId, {
    blocks,
    saved: getSavedIds( registry, clientId, blocks ),
  } );
  sync();

  // 項目数の補正を直前の操作と同じ履歴にまとめるための指定
  function ignoreNextHistory() {
    actions.__unstableMarkNextChangeAsNotPersistent?.( { history: 'ignore' } );
  }

  function sync() {
    const changes = [];
    let needsSync = false;
    for ( const [ id, list ] of lists ) {
      const attributes = editor.getBlockAttributes( id );
      if ( ! attributes ) {
        continue;
      }
      const previous = list.blocks;
      const current = editor.getBlocks( id );
      // 件数が同じまま変わった親属性や、移動と補充が同時の親も検査対象
      const mismatch = ! current.length || attributes.items !== current.length;
      if ( current === previous && ! mismatch ) {
        continue;
      }
      list.blocks = current;
      changes.push( {
        id,
        previous,
        current,
        next: current,
        saved: list.saved,
      } );
      if ( mismatch || current.length > previous.length ) {
        needsSync = true;
      }
    }
    if ( ! needsSync ) {
      return;
    }

    const rejected = rejectOverflow( changes, editor );
    registry.batch( () => {
      // 同一IDの二重登録を避けるための、全移動先からの先行取り外し
      for ( const { id, kept } of changes ) {
        if ( kept ) {
          ignoreNextHistory();
          actions.replaceInnerBlocks( id, kept, false );
        }
      }
      for ( const { id, current, kept, next } of changes ) {
        if ( ! lists.has( id ) || ! editor.getBlockAttributes( id ) ) {
          continue;
        }
        // 全件削除時と初回の空のタイムラインへの1件の補充
        const result = next.length ? next : [ createBlock( ITEM_NAME ) ];
        if ( result !== ( kept || current ) ) {
          ignoreNextHistory();
          actions.replaceInnerBlocks( id, result, false );
        }
        lists.get( id ).blocks = result;
        if ( editor.getBlockAttributes( id )?.items !== result.length ) {
          ignoreNextHistory();
          actions.updateBlockAttributes( id, { items: result.length } );
        }
      }
    } );

    if ( rejected.size ) {
      // 標準の複製処理が最後に選択した、存在しない複製先から親への選択の復帰
      queueMicrotask( () => {
        for ( const selected of [
          editor.getBlockSelectionStart(),
          editor.getBlockSelectionEnd(),
        ] ) {
          const parent = rejected.get( selected );
          if ( lists.has( parent ) && ! editor.getBlock( selected ) ) {
            actions.selectBlock( parent );
            break;
          }
        }
      } );
    }
  }

  return () => {
    lists.delete( clientId );
    if ( ! lists.size ) {
      state.unsubscribe();
      timelines.delete( registry );
    }
  };
}
