// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result7 _$Result7FromJson(Map<String, dynamic> json) => Result7(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result7ToJson(Result7 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
