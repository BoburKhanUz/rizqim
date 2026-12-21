// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines _$LinesFromJson(Map<String, dynamic> json) => Lines(
  key: StatementLine.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  count: (json['count'] as num).toInt(),
);

Map<String, dynamic> _$LinesToJson(Lines instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'count': instance.count,
};
