// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'wallet.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Wallet _$WalletFromJson(Map<String, dynamic> json) => Wallet(
  opening: json['opening'] as String,
  closing: json['closing'] as String,
  movement: json['movement'] as String,
  rowsCount: (json['rows_count'] as num).toInt(),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$WalletToJson(Wallet instance) => <String, dynamic>{
  'opening': instance.opening,
  'closing': instance.closing,
  'movement': instance.movement,
  'rows_count': instance.rowsCount,
  'lines': instance.lines,
};
