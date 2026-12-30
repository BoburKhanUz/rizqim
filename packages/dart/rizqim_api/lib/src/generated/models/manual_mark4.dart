// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'marked_by4.dart';
import 'approved_by4.dart';

part 'manual_mark4.g.dart';

@JsonSerializable()
class ManualMark4 {
  const ManualMark4({
    required this.terminal,
    required this.number,
    required this.issuedAt,
    required this.sign,
    required this.reason,
    required this.hasPhoto,
    required this.mayBeRegistered,
    required this.markedBy,
    required this.approvedBy,
    required this.byRizqim,
    required this.createdAt,
  });

  factory ManualMark4.fromJson(Map<String, Object?> json) =>
      _$ManualMark4FromJson(json);

  final String terminal;
  final String number;
  @JsonKey(name: 'issued_at')
  final String issuedAt;
  final String? sign;
  final String reason;
  @JsonKey(name: 'has_photo')
  final bool hasPhoto;
  @JsonKey(name: 'may_be_registered')
  final bool mayBeRegistered;
  @JsonKey(name: 'marked_by')
  final MarkedBy4? markedBy;
  @JsonKey(name: 'approved_by')
  final ApprovedBy4? approvedBy;
  @JsonKey(name: 'by_rizqim')
  final bool byRizqim;
  @JsonKey(name: 'created_at')
  final String createdAt;

  Map<String, Object?> toJson() => _$ManualMark4ToJson(this);
}
