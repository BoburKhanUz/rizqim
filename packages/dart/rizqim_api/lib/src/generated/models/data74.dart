// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'issues.dart';

part 'data74.g.dart';

@JsonSerializable()
class Data74 {
  const Data74({required this.issues, required this.nextCursor});

  factory Data74.fromJson(Map<String, Object?> json) => _$Data74FromJson(json);

  final List<Issues> issues;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data74ToJson(this);
}
