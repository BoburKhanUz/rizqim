// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data38.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data38 _$Data38FromJson(Map<String, dynamic> json) => Data38(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data38ToJson(Data38 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
