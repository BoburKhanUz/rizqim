// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'approved_by8.g.dart';

@JsonSerializable()
class ApprovedBy8 {
  const ApprovedBy8({required this.id, required this.name});

  factory ApprovedBy8.fromJson(Map<String, Object?> json) =>
      _$ApprovedBy8FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$ApprovedBy8ToJson(this);
}
