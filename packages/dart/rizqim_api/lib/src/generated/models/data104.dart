// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items8.dart';
import 'pagination.dart';

part 'data104.g.dart';

@JsonSerializable()
class Data104 {
  const Data104({
    required this.items,
    required this.unreadCount,
    required this.pagination,
  });

  factory Data104.fromJson(Map<String, Object?> json) =>
      _$Data104FromJson(json);

  final List<Items8> items;
  @JsonKey(name: 'unread_count')
  final int unreadCount;
  final Pagination pagination;

  Map<String, Object?> toJson() => _$Data104ToJson(this);
}
