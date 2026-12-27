// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch_status.dart';

part 'branches6.g.dart';

@JsonSerializable()
class Branches6 {
  const Branches6({
    required this.id,
    required this.name,
    required this.status,
    required this.alertReady,
  });

  factory Branches6.fromJson(Map<String, Object?> json) =>
      _$Branches6FromJson(json);

  final int id;
  final String name;
  final BranchStatus status;
  @JsonKey(name: 'alert_ready')
  final bool alertReady;

  Map<String, Object?> toJson() => _$Branches6ToJson(this);
}
