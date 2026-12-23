// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'summary9.g.dart';

@JsonSerializable()
class Summary9 {
  const Summary9({
    required this.count,
    required this.negative,
    this.value,
    this.unpriced,
  });

  factory Summary9.fromJson(Map<String, Object?> json) =>
      _$Summary9FromJson(json);

  final int count;
  final int negative;
  final String? value;
  final int? unpriced;

  Map<String, Object?> toJson() => _$Summary9ToJson(this);
}
