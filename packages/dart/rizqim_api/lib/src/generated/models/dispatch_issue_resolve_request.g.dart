// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_issue_resolve_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchIssueResolveRequest _$DispatchIssueResolveRequestFromJson(
  Map<String, dynamic> json,
) => DispatchIssueResolveRequest(
  decision: CourierIssueDecision.fromJson(json['decision'] as String),
  note: json['note'] as String?,
);

Map<String, dynamic> _$DispatchIssueResolveRequestToJson(
  DispatchIssueResolveRequest instance,
) => <String, dynamic>{'decision': instance.decision, 'note': instance.note};
