// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'problems.dart';

part 'mxik.g.dart';

@JsonSerializable()
class Mxik {
  const Mxik({
    required this.status,
    required this.detail,
    required this.checked,
    required this.problems,
  });

  factory Mxik.fromJson(Map<String, Object?> json) => _$MxikFromJson(json);

  final String status;
  final String? detail;
  final int checked;
  final List<Problems> problems;

  Map<String, Object?> toJson() => _$MxikToJson(this);
}
