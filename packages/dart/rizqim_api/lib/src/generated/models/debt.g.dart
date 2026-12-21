// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'debt.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Debt _$DebtFromJson(Map<String, dynamic> json) => Debt(
  opening: json['opening'] as String,
  closing: json['closing'] as String,
  movement: json['movement'] as String,
  rowsCount: (json['rows_count'] as num).toInt(),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$DebtToJson(Debt instance) => <String, dynamic>{
  'opening': instance.opening,
  'closing': instance.closing,
  'movement': instance.movement,
  'rows_count': instance.rowsCount,
  'lines': instance.lines,
};
