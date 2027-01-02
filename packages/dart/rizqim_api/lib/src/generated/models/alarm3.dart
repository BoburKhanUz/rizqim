// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm3.g.dart';

@JsonSerializable()
class Alarm3 {
  const Alarm3({required this.done, required this.staffName});

  factory Alarm3.fromJson(Map<String, Object?> json) => _$Alarm3FromJson(json);

  final bool done;
  @JsonKey(name: 'staff_name')
  final String? staffName;

  Map<String, Object?> toJson() => _$Alarm3ToJson(this);
}
