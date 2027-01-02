// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data376.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data376 _$Data376FromJson(Map<String, dynamic> json) => Data376(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
  already: json['already'] as bool,
);

Map<String, dynamic> _$Data376ToJson(Data376 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
  'already': instance.already,
};
