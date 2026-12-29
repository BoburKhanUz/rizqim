// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'closed_by8.dart';

part 'last_close.g.dart';

@JsonSerializable()
class LastClose {
  const LastClose({
    required this.shiftUuid,
    required this.zNumber,
    required this.countedCash,
    required this.closedAt,
    required this.closedBy,
  });

  factory LastClose.fromJson(Map<String, Object?> json) =>
      _$LastCloseFromJson(json);

  @JsonKey(name: 'shift_uuid')
  final String shiftUuid;
  @JsonKey(name: 'z_number')
  final int? zNumber;
  @JsonKey(name: 'counted_cash')
  final String countedCash;
  @JsonKey(name: 'closed_at')
  final String? closedAt;
  @JsonKey(name: 'closed_by')
  final ClosedBy8? closedBy;

  Map<String, Object?> toJson() => _$LastCloseToJson(this);
}
