// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data386.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data386 _$Data386FromJson(Map<String, dynamic> json) => Data386(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data386ToJson(Data386 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
