// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'recorded_by14.g.dart';

@JsonSerializable()
class RecordedBy14 {
  const RecordedBy14({required this.id, required this.name});

  factory RecordedBy14.fromJson(Map<String, Object?> json) =>
      _$RecordedBy14FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$RecordedBy14ToJson(this);
}
