// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_override_confirm_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchOverrideConfirmRequest _$DispatchOverrideConfirmRequestFromJson(
  Map<String, dynamic> json,
) => DispatchOverrideConfirmRequest(
  reason: json['reason'] as String,
  version: (json['version'] as num?)?.toInt(),
);

Map<String, dynamic> _$DispatchOverrideConfirmRequestToJson(
  DispatchOverrideConfirmRequest instance,
) => <String, dynamic>{'reason': instance.reason, 'version': instance.version};
