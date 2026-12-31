// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel8.dart';
import 'branch19.dart';
import 'category.dart';
import 'products.dart';
import 'availability.dart';

part 'data425.g.dart';

@JsonSerializable()
class Data425 {
  const Data425({
    required this.channel,
    required this.menuVersion,
    required this.branch,
    required this.categories,
    required this.products,
    required this.availability,
  });

  factory Data425.fromJson(Map<String, Object?> json) =>
      _$Data425FromJson(json);

  final Channel8 channel;
  @JsonKey(name: 'menu_version')
  final String menuVersion;
  final Branch19 branch;
  final List<Category> categories;
  final List<Products> products;
  final Availability availability;

  Map<String, Object?> toJson() => _$Data425ToJson(this);
}
