// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'taken9.dart';
import 'refunded10.dart';

part 'banquets4.g.dart';

@JsonSerializable()
class Banquets4 {
  const Banquets4({required this.taken, required this.refunded});

  factory Banquets4.fromJson(Map<String, Object?> json) =>
      _$Banquets4FromJson(json);

  final Taken9 taken;
  final Refunded10 refunded;

  Map<String, Object?> toJson() => _$Banquets4ToJson(this);
}
