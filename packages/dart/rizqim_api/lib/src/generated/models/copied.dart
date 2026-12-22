// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'copied.g.dart';

@JsonSerializable()
class Copied {
  const Copied({
    required this.target,
    required this.id,
    required this.versionNo,
  });

  factory Copied.fromJson(Map<String, Object?> json) => _$CopiedFromJson(json);

  final String target;
  final int id;
  @JsonKey(name: 'version_no')
  final int versionNo;

  Map<String, Object?> toJson() => _$CopiedToJson(this);
}
