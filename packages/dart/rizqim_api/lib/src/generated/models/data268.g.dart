// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data268.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data268 _$Data268FromJson(Map<String, dynamic> json) => Data268(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data268ToJson(Data268 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
