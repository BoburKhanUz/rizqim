// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items.dart';
import 'pagination.dart';

part 'data38.g.dart';

@JsonSerializable()
class Data38 {
  const Data38({
    required this.items,
    required this.unreadCount,
    required this.pagination,
  });

  factory Data38.fromJson(Map<String, Object?> json) => _$Data38FromJson(json);

  final List<Items> items;
  @JsonKey(name: 'unread_count')
  final int unreadCount;
  final Pagination pagination;

  Map<String, Object?> toJson() => _$Data38ToJson(this);
}
