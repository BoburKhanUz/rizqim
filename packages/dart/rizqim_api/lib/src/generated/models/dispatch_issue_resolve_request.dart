// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_issue_decision.dart';

part 'dispatch_issue_resolve_request.g.dart';

/// POST /dispatch/issues/{uuid}/resolve (7.3).
@JsonSerializable()
class DispatchIssueResolveRequest {
  const DispatchIssueResolveRequest({required this.decision, this.note});

  factory DispatchIssueResolveRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchIssueResolveRequestFromJson(json);

  /// One of the issue's own `decisions`.
  ///
  /// | |.
  /// |---|.
  /// | `mark_delivered` <br/> The order is still open: deliver it (an ordinary transition) |.
  /// | `dismiss` <br/>  |.
  /// | `cash_kept` <br/> A cancelled order was delivered and paid in cash: the store keeps the money |.
  /// | `cash_returned` <br/> The same, and the money went back to the customer (K2: the courier holds nothing of the order any more, no entry) |.
  /// | `cash_settled` <br/> K2: the courier settled with the store outside the system: they hold nothing of the order any more, no entry |.
  final CourierIssueDecision decision;
  final String? note;

  Map<String, Object?> toJson() => _$DispatchIssueResolveRequestToJson(this);
}
