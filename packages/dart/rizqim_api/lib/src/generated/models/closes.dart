// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'closes.g.dart';

@JsonSerializable()
class Closes {
  const Closes({required this.products, required this.variants});

  factory Closes.fromJson(Map<String, Object?> json) => _$ClosesFromJson(json);

  final List<int> products;
  final List<int> variants;

  Map<String, Object?> toJson() => _$ClosesToJson(this);
}
