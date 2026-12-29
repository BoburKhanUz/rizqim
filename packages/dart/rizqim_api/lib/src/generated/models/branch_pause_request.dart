// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branch_pause_request.g.dart';

/// POST /owner/branches/{id}/pause: for so many minutes (the server's clock counts) or until the branch closes. One of.
/// the two, never both.
@JsonSerializable()
class BranchPauseRequest {
  const BranchPauseRequest({this.minutes, this.untilClose});

  factory BranchPauseRequest.fromJson(Map<String, Object?> json) =>
      _$BranchPauseRequestFromJson(json);

  /// From now, by the server's clock: 15, 30, 60 or 120. Not together with `until_close`.
  final int? minutes;

  /// `true`: until the end of the working hours the branch is in now. One of `minutes` and `until_close` is required.
  @JsonKey(name: 'until_close')
  final bool? untilClose;

  Map<String, Object?> toJson() => _$BranchPauseRequestToJson(this);
}
