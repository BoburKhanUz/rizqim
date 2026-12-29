// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'closes2.g.dart';

@JsonSerializable()
class Closes2 {
  const Closes2({required this.products, required this.variants});

  factory Closes2.fromJson(Map<String, Object?> json) =>
      _$Closes2FromJson(json);

  final List<int> products;
  final List<int> variants;

  Map<String, Object?> toJson() => _$Closes2ToJson(this);
}
