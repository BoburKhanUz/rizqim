// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_resolve_failure_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchResolveFailureRequest _$DispatchResolveFailureRequestFromJson(
  Map<String, dynamic> json,
) => DispatchResolveFailureRequest(
  decision: FailureDecision.fromJson(json['decision'] as String),
  cancelReason: json['cancel_reason'] == null
      ? null
      : DispatchResolveFailureRequestCancelReason.fromJson(
          json['cancel_reason'] as String?,
        ),
  version: (json['version'] as num?)?.toInt(),
);

Map<String, dynamic> _$DispatchResolveFailureRequestToJson(
  DispatchResolveFailureRequest instance,
) => <String, dynamic>{
  'decision': instance.decision,
  'cancel_reason': instance.cancelReason,
  'version': instance.version,
};
