// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items5.dart';
import 'pagination.dart';

part 'data74.g.dart';

@JsonSerializable()
class Data74 {
  const Data74({
    required this.items,
    required this.unreadCount,
    required this.pagination,
  });

  factory Data74.fromJson(Map<String, Object?> json) => _$Data74FromJson(json);

  final List<Items5> items;
  @JsonKey(name: 'unread_count')
  final int unreadCount;
  final Pagination pagination;

  Map<String, Object?> toJson() => _$Data74ToJson(this);
}
