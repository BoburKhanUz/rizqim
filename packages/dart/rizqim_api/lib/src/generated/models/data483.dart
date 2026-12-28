// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'shift9.dart';
import 'report3.dart';

part 'data483.g.dart';

@JsonSerializable()
class Data483 {
  const Data483({required this.shift, required this.report});

  factory Data483.fromJson(Map<String, Object?> json) =>
      _$Data483FromJson(json);

  final Shift9 shift;
  final Report3 report;

  Map<String, Object?> toJson() => _$Data483ToJson(this);
}
