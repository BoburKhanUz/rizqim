// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'copied.dart';
import 'skipped.dart';

part 'data135.g.dart';

@JsonSerializable()
class Data135 {
  const Data135({required this.copied, required this.skipped});

  factory Data135.fromJson(Map<String, Object?> json) =>
      _$Data135FromJson(json);

  final List<Copied> copied;
  final List<Skipped> skipped;

  Map<String, Object?> toJson() => _$Data135ToJson(this);
}
