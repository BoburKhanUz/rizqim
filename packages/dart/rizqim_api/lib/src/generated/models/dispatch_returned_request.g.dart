// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_returned_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchReturnedRequest _$DispatchReturnedRequestFromJson(
  Map<String, dynamic> json,
) => DispatchReturnedRequest(
  result: ReturnResult.fromJson(json['result'] as String),
  note: json['note'] as String?,
  version: (json['version'] as num?)?.toInt(),
);

Map<String, dynamic> _$DispatchReturnedRequestToJson(
  DispatchReturnedRequest instance,
) => <String, dynamic>{
  'result': instance.result,
  'note': instance.note,
  'version': instance.version,
};
