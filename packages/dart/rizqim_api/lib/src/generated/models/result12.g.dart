// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result12 _$Result12FromJson(Map<String, dynamic> json) => Result12(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result12ToJson(Result12 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
