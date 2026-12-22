// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines8 _$Lines8FromJson(Map<String, dynamic> json) => Lines8(
  key: StatementLine.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  count: (json['count'] as num).toInt(),
);

Map<String, dynamic> _$Lines8ToJson(Lines8 instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'count': instance.count,
};
