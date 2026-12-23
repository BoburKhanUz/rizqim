// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data278.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data278 _$Data278FromJson(Map<String, dynamic> json) => Data278(
  branchId: (json['branch_id'] as num).toInt(),
  changed: (json['changed'] as List<dynamic>)
      .map((e) => Changed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data278ToJson(Data278 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'changed': instance.changed,
};
