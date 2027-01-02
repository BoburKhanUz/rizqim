// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'stop_list_subject.dart';
import 'closes2.dart';

part 'data392.g.dart';

@JsonSerializable()
class Data392 {
  const Data392({
    required this.id,
    required this.branchId,
    required this.type,
    required this.subjectId,
    required this.subjectUuid,
    required this.name,
    required this.reason,
    required this.until,
    required this.createdBy,
    required this.createdByName,
    required this.createdAt,
    this.closes,
  });

  factory Data392.fromJson(Map<String, Object?> json) =>
      _$Data392FromJson(json);

  final int id;
  @JsonKey(name: 'branch_id')
  final int branchId;
  final StopListSubject type;
  @JsonKey(name: 'subject_id')
  final int subjectId;
  @JsonKey(name: 'subject_uuid')
  final String? subjectUuid;
  final String? name;
  final String? reason;
  final String? until;
  @JsonKey(name: 'created_by')
  final int? createdBy;
  @JsonKey(name: 'created_by_name')
  final String? createdByName;
  @JsonKey(name: 'created_at')
  final String? createdAt;
  final Closes2? closes;

  Map<String, Object?> toJson() => _$Data392ToJson(this);
}
