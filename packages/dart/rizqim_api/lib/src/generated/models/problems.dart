// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'products4.dart';

part 'problems.g.dart';

@JsonSerializable()
class Problems {
  const Problems({
    required this.mxik,
    required this.packageCode,
    required this.problem,
    required this.text,
    required this.replacement,
    required this.products,
    required this.charges,
  });

  factory Problems.fromJson(Map<String, Object?> json) =>
      _$ProblemsFromJson(json);

  final String mxik;
  @JsonKey(name: 'package_code')
  final String? packageCode;
  final String problem;
  final String text;
  final String? replacement;
  final List<Products4> products;
  final List<String> charges;

  Map<String, Object?> toJson() => _$ProblemsToJson(this);
}
