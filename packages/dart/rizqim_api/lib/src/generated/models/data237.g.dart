// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data237.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data237 _$Data237FromJson(Map<String, dynamic> json) => Data237(
  id: (json['id'] as num).toInt(),
  uuid: json['uuid'] as String,
  name: json['name'] as String,
  perPersonPrice: json['per_person_price'] as String,
  minimumGuests: (json['minimum_guests'] as num).toInt(),
  included: (json['included'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  description: json['description'] as String?,
  isActive: json['is_active'] as bool,
  sortOrder: (json['sort_order'] as num).toInt(),
  items: (json['items'] as List<dynamic>)
      .map((e) => Items12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data237ToJson(Data237 instance) => <String, dynamic>{
  'id': instance.id,
  'uuid': instance.uuid,
  'name': instance.name,
  'per_person_price': instance.perPersonPrice,
  'minimum_guests': instance.minimumGuests,
  'included': instance.included,
  'description': instance.description,
  'is_active': instance.isActive,
  'sort_order': instance.sortOrder,
  'items': instance.items,
};
