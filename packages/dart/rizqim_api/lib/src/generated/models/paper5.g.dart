// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'paper5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Paper5 _$Paper5FromJson(Map<String, dynamic> json) => Paper5(
  number: json['number'] as String?,
  date: json['date'] == null ? null : DateTime.parse(json['date'] as String),
  supplier: json['supplier'] as String?,
);

Map<String, dynamic> _$Paper5ToJson(Paper5 instance) => <String, dynamic>{
  'number': instance.number,
  'date': instance.date?.toIso8601String(),
  'supplier': instance.supplier,
};
