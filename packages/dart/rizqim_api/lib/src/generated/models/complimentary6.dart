// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'complimentary6.g.dart';

@JsonSerializable()
class Complimentary6 {
  const Complimentary6({required this.count, required this.amount});

  factory Complimentary6.fromJson(Map<String, Object?> json) =>
      _$Complimentary6FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Complimentary6ToJson(this);
}
