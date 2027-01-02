// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alarm6.g.dart';

@JsonSerializable()
class Alarm6 {
  const Alarm6({required this.done, required this.staffName});

  factory Alarm6.fromJson(Map<String, Object?> json) => _$Alarm6FromJson(json);

  final bool done;
  @JsonKey(name: 'staff_name')
  final String? staffName;

  Map<String, Object?> toJson() => _$Alarm6ToJson(this);
}
